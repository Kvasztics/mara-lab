"""Line-line fillet geometry, endpoint order and actionable parser diagnostics."""
import copy
import math
import sys
from pathlib import Path
import unittest
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'core/cad'))
from program import Program,compile_program
from drawing import DrawingError,normalize

class FilletTests(unittest.TestCase):
    def test_rectangle(self):
        d=compile_program("line('bottom',0,0,100,0)\nline('left',0,0,0,60)\nline('top',0,60,100,60)\nline('right',100,0,100,60)\nfillet('top','right',10,id='r10')\ndim_width('bottom')\ndim_height('left')")
        e={e['id']:e for e in d['entities']};arc=e['r10']
        for key,want in [('cx',90),('cy',50),('radius',10),('start_angle',0),('end_angle',90)]:self.assertAlmostEqual(arc[key],want)
        for a,b in zip(e['top']['end'],[90,60]):self.assertAlmostEqual(a,b)
        for a,b in zip(e['right']['end'],[100,50]):self.assertAlmostEqual(a,b)
        self.assertEqual([e['text'] for e in d['entities'] if e['type']=='text'],['100 mm','60 mm'])
        normalize(d)

    def test_angles_orientations_and_tangency(self):
        for angle in [20,45,60,90,120,160]:
            for rotation in [0,37,190]:
                for reverse in [False,True]:
                    def point(a):return [13+100*math.cos(math.radians(a)),-7+100*math.sin(math.radians(a))]
                    c=[13,-7];p=point(rotation);q=point(rotation+angle)
                    a=[p,c] if reverse else [c,p];b=[c,q] if reverse else [q,c]
                    source=f"line('a',{a[0][0]},{a[0][1]},{a[1][0]},{a[1][1]})\nline('b',{b[0][0]},{b[0][1]},{b[1][0]},{b[1][1]})\nfillet('a','b',2,id='f')"
                    e={e['id']:e for e in compile_program(source)['entities']};f=e['f'];center=[f['cx'],f['cy']]
                    contacts=[]
                    for name,far in [('a',p),('b',q)]:
                        line=e[name];near=min([line['start'],line['end']],key=lambda t:math.dist(t,c));contacts.append(near)
                        self.assertAlmostEqual(math.dist(near,center),2,places=7)
                        radial=[near[k]-center[k] for k in (0,1)];direction=[far[k]-near[k] for k in (0,1)]
                        self.assertAlmostEqual(sum(radial[k]*direction[k] for k in (0,1)),0,places=6)
                    ends=[[center[0]+2*math.cos(math.radians(t)),center[1]+2*math.sin(math.radians(t))] for t in [f['start_angle'],f['end_angle']]]
                    for end in ends:self.assertLess(min(math.dist(end,p) for p in contacts),1e-7)
                    self.assertAlmostEqual((f['end_angle']-f['start_angle'])%360,180-angle,places=7)

    def test_rejection_and_atomicity(self):
        p=Program();p.compile("line('a',0,0,10,0)\nline('b',0,0,0,10)\ncircle('c',20,20,radius=1)")
        for args,kw in [(('a','b',10),{}),(('a','b',11),{}),(('a','b',0),{}),(('a','a',1),{}),(('a','c',1),{}),(('a','b',1),{'id':'a'}),(('a','b',1),{'id':'bad id'})]:
            before=copy.deepcopy(p.drawing)
            with self.assertRaises(DrawingError):p.fillet(*args,**kw)
            self.assertEqual(p.drawing,before)
        for source,needle in [("line('a',0,0,10,0)\nline('b',20,0,20,10)\nfillet('a','b',1)",'shared endpoint'),("line('a',0,0,10,0)\nline('b',0,0,-10,0)\nfillet('a','b',1)",'collinear')]:
            with self.assertRaisesRegex(DrawingError,needle):compile_program(source)

    def test_messages_and_comments(self):
        cases=[("// hello\nline('a',0,0,1,0)",'use #'),("line('a',0,0,1,0)\ndim_width(a)",'must be quoted'),("line('a',0,0,1,0)\nline('a',0,0,2,0)",'already exists'),("polyline('p',[(0,0),arc('a',0,0,1,0,90)])",'nested CAD calls'),("text('t',1,2,height=3)","missing a required argument: 'value'")]
        for source,needle in cases:
            with self.subTest(source=source):
                with self.assertRaisesRegex(DrawingError,needle):compile_program(source)
        d=compile_program("# accepted comment\nline('a',0,0,10,0) # comment\nline('b',0,0,0,10)\nfillet('a','b',1)")
        self.assertEqual(len(d['entities']),3)
        # Floor division is deliberately not silently converted into a comment.
        with self.assertRaises(DrawingError):compile_program("x=5//2\nline('a',0,0,x,0)")

    def test_base_and_layer(self):
        base=compile_program("layer('geometry',color=7)\nline('a',0,0,20,0)\nline('b',0,0,0,20)")
        before=copy.deepcopy(base)
        d=compile_program("layer('annotations',color=4)\nfillet('a','b',5,id='round')",base)
        self.assertEqual(base,before)
        self.assertEqual(d['entities'][-1]['layer'],'geometry')

if __name__=='__main__':unittest.main()
