"""Run: python3 -m unittest discover -s tests -p cad_core.py -v"""
import copy
import importlib.util
import json
import math
from pathlib import Path
import tempfile
import unittest
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('mara_cad', ROOT/'core/cad/drawing.py')
cad = importlib.util.module_from_spec(spec)
spec.loader.exec_module(cad)


def document(*entities):
    return dict(schema_version=1,units='mm',title='CAD próba',entities=list(entities))


class CoreTests(unittest.TestCase):
    def test_sample_dimensions_and_circle_centers(self):
        drawing = cad.normalize(json.loads((ROOT/'examples/cad/plate.json').read_text()))
        plate = drawing['entities'][0]
        self.assertEqual(plate['points'], [[0,0],[120,0],[120,80],[0,80]])
        circles = [e for e in drawing['entities'] if e['type']=='circle']
        self.assertEqual({(e['cx'],e['cy'],e['radius']) for e in circles}, {(10,10,3),(110,10,3),(10,70,3),(110,70,3)})

    def test_rectangle_rotation_and_closed_polyline(self):
        r = dict(id='r',type='rectangle',x=10,y=20,width=30,height=10,rotation=90)
        d = cad.normalize(document(r))
        for got,want in zip(d['entities'][0]['points'], [[10,20],[10,50],[0,50],[0,20]]):
            for a,b in zip(got,want): self.assertAlmostEqual(a,b)
        poly = dict(id='p',type='polyline',points=[[0,0],[10,0],[0,10],[0,0]],closed=True)
        self.assertEqual(len(cad.normalize(document(poly))['entities'][0]['points']),3)

    def test_arc_wrapping_extents_and_svg_orientation(self):
        e = dict(id='a',type='arc',cx=0,cy=0,radius=10,start_angle=350,end_angle=10)
        d=cad.normalize(document(e));b=cad.bounds(d)
        for got,want in zip(b,[10*math.cos(math.radians(10)),-10*math.sin(math.radians(10)),10,10*math.sin(math.radians(10))]):
            self.assertAlmostEqual(got,want)
        self.assertIn(' 0 0 0 ',cad.svg_text(d))
        e.update(start_angle=10,end_angle=350)
        d=cad.normalize(document(e)); self.assertIn(' 0 1 0 ',cad.svg_text(d))
        self.assertAlmostEqual(cad.bounds(d)[0],-10)

    def test_invalid_geometry_and_unknown_fields(self):
        valid=dict(id='c',type='circle',cx=0,cy=0,radius=3)
        bad=[]
        for key,value in [('radius',0),('radius',-1),('radius',True),('radius',float('nan')),('cx',float('inf')),('cx',10**400),('diameter',6),('layer','missing')]:
            e=copy.deepcopy(valid);e[key]=value;bad.append(document(e))
        bad += [document(valid,valid),document(dict(id='x',type='line',start=[0,0],end=[0,0])),document(dict(id='a',type='arc',cx=0,cy=0,radius=1,start_angle=0,end_angle=360)),document(dict(id='t',type='text',x=0,y=0,text='bad\n0\nEOF',height=2))]
        for source in bad:
            with self.subTest(source=repr(source)[:100]),self.assertRaises(cad.DrawingError):cad.normalize(source)
        wrong=document(valid);wrong['units']='inch'
        with self.assertRaises(cad.DrawingError):cad.normalize(wrong)

    def test_text_escaping_encoding_and_xml(self):
        d=cad.normalize(document(dict(id='t',type='text',x=0,y=0,text='<script>Őrült & árv íz</script>',height=3)))
        svg=cad.svg_text(d);ET.fromstring(svg)
        self.assertIn('&lt;script&gt;',svg);self.assertNotIn('<script>',svg)
        self.assertIn('Őrült',cad.dxf_bytes(d).decode('cp1250'))
        self.assertNotIn('<script>Őrült',cad.html_preview(d,svg))

    def test_determinism_outputs_and_no_silent_overwrite(self):
        source=document(dict(id='c',type='circle',cx=0,cy=0,radius=3))
        with tempfile.TemporaryDirectory() as folder:
            prefix=Path(folder)/'part';report=cad.generate(source,prefix)
            self.assertEqual(report['units'],'mm')
            self.assertEqual({p.suffix for p in Path(folder).iterdir()},{'.json','.svg','.html','.dxf'})
            before={p.name:p.read_bytes() for p in Path(folder).iterdir()}
            with self.assertRaises(cad.DrawingError):cad.generate(source,prefix)
            self.assertEqual(before,{p.name:p.read_bytes() for p in Path(folder).iterdir()})
            self.assertEqual(cad.generate(source,prefix,True),report)
            invalid=document(dict(id='c',type='circle',cx=0,cy=0,radius=-1))
            with self.assertRaises(cad.DrawingError):cad.generate(invalid,Path(folder)/'invalid')
            self.assertFalse(list(Path(folder).glob('invalid*')))
            link=Path(folder)/'linked.dxf';link.symlink_to(prefix.with_suffix('.dxf'))
            with self.assertRaises(cad.DrawingError):cad.generate(source,Path(folder)/'linked',True)

    def test_duplicate_json_fields_rejected(self):
        with tempfile.TemporaryDirectory() as folder:
            p=Path(folder)/'duplicate.json';p.write_text('{"units":"mm","units":"inch"}')
            with self.assertRaises(cad.DrawingError):cad.load_json(p)

    @unittest.skipUnless(importlib.util.find_spec('ezdxf'),'optional independent DXF reader not installed')
    def test_independent_dxf_roundtrip_and_audit(self):
        import ezdxf
        e=dict(id='arc',type='arc',cx=160,cy=30,radius=10,start_angle=350,end_angle=10)
        source=json.loads((ROOT/'examples/cad/plate.json').read_text());source['entities'].append(e)
        with tempfile.TemporaryDirectory() as folder:
            prefix=Path(folder)/'part';cad.generate(source,prefix)
            doc=ezdxf.readfile(str(prefix)+'.dxf');audit=doc.audit()
            self.assertEqual(audit.errors,[]);self.assertEqual(audit.fixes,[])
            self.assertEqual(doc.dxfversion,'AC1009')
            circles=list(doc.modelspace().query('CIRCLE'));self.assertEqual(len(circles),4)
            self.assertEqual([c.dxf.radius for c in circles],[3]*4)
            self.assertEqual(list(doc.modelspace().query('TEXT'))[0].dxf.text,'Mara CAD - próbalemez')
            arc=list(doc.modelspace().query('ARC'))[0]
            self.assertEqual((arc.dxf.start_angle,arc.dxf.end_angle),(350,10))
            plate=list(doc.modelspace().query('POLYLINE'))[0]
            self.assertTrue(plate.is_closed)
            self.assertEqual([(v.dxf.location.x,v.dxf.location.y) for v in plate.vertices],[(0,0),(120,0),(120,80),(0,80)])


if __name__=='__main__':unittest.main()
