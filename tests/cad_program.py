"""Restricted CAD language: correctness, revision isolation and rejected syntax."""
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

ROOT=Path(__file__).resolve().parents[1]
sys.path.insert(0,str(ROOT/'core/cad'))
from program import compile_program
from drawing import DrawingError, normalize, bounds

PLATE="""title('Program plate')
layer('outline', color=7)
w=120
h=80
rect('plate',0,0,w,h)
layer('holes',color=1)
circle('h1',10,10,diameter=6)
copy('h1','h2',dx=w-20)
copy('h1','h3',dy=h-20)
copy('h1','h4',dx=w-20,dy=h-20)
"""


class ProgramTests(unittest.TestCase):
    def test_general_plate_and_calculated_dimensions(self):
        d=compile_program(PLATE+"dim_width('plate')\ndim_height('plate')\ndim_diameter('h1')")
        circles=[e for e in d['entities'] if e['type']=='circle']
        self.assertEqual({(c['cx'],c['cy'],c['radius']) for c in circles},{(10,10,3),(110,10,3),(10,70,3),(110,70,3)})
        texts=[e['text'] for e in d['entities'] if e['type']=='text']
        self.assertEqual(texts,['120 mm','80 mm','DIA 6 mm'])
        byid={e['id']:e for e in d['entities']}
        self.assertEqual(byid['plate_width_line']['start'],[0,-12])
        self.assertEqual(byid['plate_width_line']['end'],[120,-12])
        self.assertEqual(byid['plate_height_line']['start'],[-12,0])
        self.assertEqual(byid['plate_height_line']['end'],[-12,80])

    def test_unrelated_geometry_rotation_and_arc(self):
        code="""polyline('triangle',[(0,0),(30,0),(15,20)],closed=True)
copy('triangle','other',dx=70)
rotate('other',90,cx=70,cy=0)
arc('arc',30,30,12,350,10)
line('diagonal',0,0,3,4)
dim('diagonal_length',0,0,3,4)
text('caption',0,-20,'Triangle and arc',height=2)
"""
        d=compile_program(code)
        self.assertEqual(d['entities'][1]['points'][0],[70,0])
        for got,want in zip(d['entities'][1]['points'][1],[70,30]):self.assertAlmostEqual(got,want)
        self.assertIn('5 mm',[e.get('text') for e in d['entities']])
        normalize(d)

    def test_revision_keeps_base_unchanged(self):
        base=compile_program(PLATE);before=json.dumps(base,sort_keys=True)
        revised=compile_program("dim_width('plate')\ndim_height('plate')",base)
        self.assertEqual(json.dumps(base,sort_keys=True),before)
        self.assertEqual(revised['entities'][:5],base['entities'])
        redone=compile_program("clear_annotations()\nmove('plate',dx=5)\ndim_width('plate')",revised)
        self.assertEqual(len([e for e in redone['entities'] if e['id']=='plate_width_text']),1)
        self.assertEqual(redone['entities'][0]['x'],5)

    def test_reject_code_execution_and_ambiguous_inputs(self):
        programs=["import os", "__import__('os')", "open('/etc/passwd')", "rect.__call__('x',0,0,2,2)",
            "for x in range(4): circle('h',x,0,1)", "x=[1][0]", "x=2**1000000", "x=1/0",
            "x=True+1", "x='abc'", "eval('1')", "rect('a',0,0,4,4);circle('a',1,1,1)",
            "circle('a',0,0,radius=3,diameter=6)", "circle('a',0,0,radius=-1)",
            "rect('a',0,0,2)", "copy('missing','copy')", "rect('a',0,0,2,2,unknown=True)",
            "rect('a',0,0,2,2);dim_width('missing')", "rect('a',0,0,2,2);dim_diameter('a')"]
        for source in programs:
            with self.subTest(source=source),self.assertRaises(DrawingError):compile_program(source)
        with self.assertRaisesRegex(DrawingError,'program line 2'):
            compile_program("rect('a',0,0,4,4)\ncircle('bad',0,0,radius=-1)")

    def test_tiny_dimensions_do_not_round_to_zero(self):
        d=compile_program("line('a',0,0,.00001,0)\ndim('d',0,0,.00001,0,offset=.00001,height=.000001)")
        self.assertIn('1e-05 mm',[e.get('text') for e in d['entities']])

    def test_program_limits(self):
        with self.assertRaises(DrawingError):compile_program('#'*65537)
        with self.assertRaises(DrawingError):compile_program('\n'.join(f'x{i}=1' for i in range(129)))
        with self.assertRaises(DrawingError):compile_program('\n'.join(f"circle('c{i}',{i},0,1)" for i in range(501)))

    @unittest.skipUnless(importlib.util.find_spec('ezdxf'),'optional independent reader not installed')
    def test_cli_export_and_base_revision(self):
        import ezdxf
        with tempfile.TemporaryDirectory() as directory:
            folder=Path(directory);p=folder/'part.cad';p.write_text(PLATE)
            command=[sys.executable,str(ROOT/'core/cad/drawing.py'),str(p),'--program','--output',str(folder/'base')]
            subprocess.run(command,check=True,capture_output=True)
            original=(folder/'base.dxf').read_bytes()
            p.write_text("dim_width('plate')\ndim_height('plate')\ndim_diameter('h1')")
            subprocess.run([*command[:-1],str(folder/'revised'),'--base',str(folder/'base.drawing.json')],check=True,capture_output=True)
            doc=ezdxf.readfile(folder/'revised.dxf');audit=doc.audit()
            self.assertFalse(audit.errors);self.assertFalse(audit.fixes)
            self.assertEqual([e.dxf.text for e in doc.modelspace().query('TEXT')],['120 mm','80 mm','DIA 6 mm'])
            self.assertEqual((folder/'base.dxf').read_bytes(),original)


if __name__=='__main__':unittest.main()
