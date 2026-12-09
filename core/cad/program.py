"""A small declarative CAD call language. Parses Python syntax but never evals/execs code."""
from __future__ import annotations
import ast
import copy
import inspect
import math
from drawing import DrawingError, normalize, bounds, MAX_COORD

MAX_PROGRAM = 65536
MAX_CALLS = 500
MAX_ENTITIES = 500


class Program:
    def __init__(self, base=None):
        if base is not None:
            normalize(base)
        self.drawing = copy.deepcopy(base) if base is not None else dict(schema_version=1,units='mm',title='Mara CAD',layers=[],entities=[])
        self.drawing.setdefault('layers',[])
        self.layer_name = '0'
        self.variables = {}
        self.commands = {name:getattr(self,name) for name in ('title','layer','rect','circle','line','arc','text','polyline','copy','move','rotate','delete','dim','dim_width','dim_height','dim_diameter','clear_annotations','fillet')}
        self.commands['rectangle']=self.rect

    @staticmethod
    def num(value):
        if type(value) not in (int,float) or abs(value)>MAX_COORD or not math.isfinite(value):
            raise DrawingError('expected a finite numeric value within +/-1000000')
        return float(value)

    def expression(self, node, depth=0):
        if depth>20: raise DrawingError('expression nesting limit exceeded')
        if isinstance(node,ast.Constant) and type(node.value) in (int,float,str,bool):
            if type(node.value) in (int,float): self.num(node.value)
            if isinstance(node.value,str) and len(node.value)>200: raise DrawingError('string length limit is 200')
            return node.value
        if isinstance(node,ast.Name):
            if node.id in self.variables: return self.variables[node.id]
            raise DrawingError(f"unknown variable '{node.id}'; object IDs must be quoted, e.g. '{node.id}'")
        if isinstance(node,ast.Call):
            raise DrawingError('nested CAD calls are not allowed; put arc(...) on its own line, not inside a polyline point list')
        if isinstance(node,(ast.List,ast.Tuple)):
            if len(node.elts)>500: raise DrawingError('point-list limit exceeded')
            return [self.expression(v,depth+1) for v in node.elts]
        if isinstance(node,ast.UnaryOp) and isinstance(node.op,(ast.UAdd,ast.USub)):
            value=self.num(self.expression(node.operand,depth+1))
            return self.num(-value if isinstance(node.op,ast.USub) else value)
        if isinstance(node,ast.BinOp) and isinstance(node.op,(ast.Add,ast.Sub,ast.Mult,ast.Div)):
            a=self.num(self.expression(node.left,depth+1));b=self.num(self.expression(node.right,depth+1))
            if isinstance(node.op,ast.Add): value=a+b
            elif isinstance(node.op,ast.Sub): value=a-b
            elif isinstance(node.op,ast.Mult): value=a*b
            else:
                if b==0: raise DrawingError('division by zero')
                value=a/b
            return self.num(value)
        raise DrawingError('only literals, numeric variables, point lists and + - * / are allowed in arguments')

    def get(self, identity):
        if not isinstance(identity,str): raise DrawingError('object reference must be an ID string')
        for entity in self.drawing['entities']:
            if entity['id']==identity: return entity
        raise DrawingError('unknown object ID: '+identity)

    def add(self, identity, kind, layer, **fields):
        if any(e['id']==identity for e in self.drawing['entities']):
            raise DrawingError(f"object ID '{identity}' already exists; use delete('{identity}') before replacing it, or choose a new ID. clear_annotations() only removes layer annotations")
        if len(self.drawing['entities'])>=MAX_ENTITIES: raise DrawingError('program output limit is 500 entities')
        entity=dict(id=identity,type=kind,layer=layer or self.layer_name,**fields)
        # Validate candidate document before changing state; a failed call leaves no partial geometry.
        candidate=copy.deepcopy(self.drawing);candidate['entities'].append(entity);normalize(candidate)
        self.drawing['entities'].append(entity)

    def title(self, value):
        if not isinstance(value,str): raise DrawingError('title expects text')
        self.drawing['title']=value

    def layer(self, name, color=7):
        definitions=self.drawing['layers']
        for definition in definitions:
            if definition['name']==name:
                definition['color']=color;break
        else: definitions.append(dict(name=name,color=color))
        self.layer_name=name

    def rect(self, id, x, y, width, height, rotation=0, layer=None):
        self.add(id,'rectangle',layer,x=x,y=y,width=width,height=height,rotation=rotation)

    def circle(self, id, cx, cy, radius=None, diameter=None, layer=None):
        if (radius is None)==(diameter is None): raise DrawingError('circle requires either radius or diameter, not both')
        r=self.num(radius) if radius is not None else self.num(diameter)/2
        self.add(id,'circle',layer,cx=cx,cy=cy,radius=r)

    def line(self, id, x1, y1, x2, y2, layer=None):
        self.add(id,'line',layer,start=[x1,y1],end=[x2,y2])

    def arc(self, id, cx, cy, radius, start, end, layer=None):
        self.add(id,'arc',layer,cx=cx,cy=cy,radius=radius,start_angle=start,end_angle=end)

    def text(self, id, x, y, value, height=3, rotation=0, layer=None):
        self.add(id,'text',layer,x=x,y=y,text=value,height=height,rotation=rotation)

    def polyline(self, id, points, closed=False, layer=None):
        self.add(id,'polyline',layer,points=points,closed=closed)

    def copy(self, source, id, dx=0, dy=0):
        entity=copy.deepcopy(self.get(source));entity['id']=id
        self.transform(entity,0,0,0,self.num(dx),self.num(dy))
        fields={k:v for k,v in entity.items() if k not in ('id','type','layer')}
        self.add(id,entity['type'],entity['layer'],**fields)

    def move(self, id, dx=0, dy=0):
        entity=self.get(id);self.transform(entity,0,0,0,self.num(dx),self.num(dy))

    def rotate(self, id, angle, cx=0, cy=0):
        self.transform(self.get(id),self.num(angle),self.num(cx),self.num(cy),0,0)

    @staticmethod
    def transform(e, angle, cx, cy, dx, dy):
        a=math.radians(angle);c,s=math.cos(a),math.sin(a)
        def point(x,y): return [cx+(x-cx)*c-(y-cy)*s+dx,cy+(x-cx)*s+(y-cy)*c+dy]
        if e['type'] in ('rectangle','text'):
            e['x'],e['y']=point(e['x'],e['y']);e['rotation']=(e.get('rotation',0)+angle)%360
        elif e['type'] in ('circle','arc'):
            e['cx'],e['cy']=point(e['cx'],e['cy'])
            if e['type']=='arc':
                e['start_angle']=(e['start_angle']+angle)%360;e['end_angle']=(e['end_angle']+angle)%360
        elif e['type']=='line':e['start'],e['end']=point(*e['start']),point(*e['end'])
        elif e['type']=='polyline':e['points']=[point(*p) for p in e['points']]

    def delete(self, id):
        self.drawing['entities'].remove(self.get(id))

    def fillet(self, first, second, radius, id=None, layer=None):
        """Trim two straight segments at their unique common endpoint; commit atomically."""
        a,b=self.get(first),self.get(second)
        if a is b: raise DrawingError('fillet needs two different line IDs')
        if a['type']!='line' or b['type']!='line':
            raise DrawingError('fillet currently supports two line objects only; use separate line segments, not rect/polyline/arc')
        r=self.num(radius)
        if r<0.000001: raise DrawingError('fillet radius must be at least 0.000001 mm')
        shared=[(i,j) for i in ('start','end') for j in ('start','end')
                if math.dist(a[i],b[j])<=1e-7]
        if len(shared)!=1:
            raise DrawingError('fillet needs exactly one shared endpoint (tolerance 0.0000001 mm); it does not extend or intersect lines')
        ai,bi=shared[0];corner=a[ai]
        ao=a['end' if ai=='start' else 'start'];bo=b['end' if bi=='start' else 'start']
        la,lb=math.dist(corner,ao),math.dist(corner,bo)
        u=[(ao[k]-corner[k])/la for k in (0,1)]
        v=[(bo[k]-corner[k])/lb for k in (0,1)]
        dot=max(-1.,min(1.,sum(u[k]*v[k] for k in (0,1))))
        cross=u[0]*v[1]-u[1]*v[0]
        if abs(cross)<1e-9:
            raise DrawingError('fillet cannot round collinear or overlapping lines')
        theta=math.acos(dot);distance=r/math.tan(theta/2)
        maximum=min(la,lb)*math.tan(theta/2)
        if min(la,lb)-distance<0.000001:
            raise DrawingError(f'fillet radius {r:g} mm is too large; it must be smaller than {maximum:.12g} mm and leave both lines at least 0.000001 mm long')
        bisector=[u[k]+v[k] for k in (0,1)];length=math.hypot(*bisector)
        center=[corner[k]+bisector[k]/length*r/math.sin(theta/2) for k in (0,1)]
        pa=[corner[k]+u[k]*distance for k in (0,1)]
        pb=[corner[k]+v[k]*distance for k in (0,1)]
        start=math.degrees(math.atan2(pa[1]-center[1],pa[0]-center[0]))%360
        end=math.degrees(math.atan2(pb[1]-center[1],pb[0]-center[0]))%360
        if (end-start)%360>180: start,end=end,start
        identity=id if id is not None else first+'_'+second+'_fillet'
        if any(e['id']==identity for e in self.drawing['entities']):
            raise DrawingError(f"fillet arc ID '{identity}' already exists; choose another id or delete the old arc")
        if len(self.drawing['entities'])>=MAX_ENTITIES: raise DrawingError('program output limit is 500 entities')
        candidate=copy.deepcopy(self.drawing)
        for e in candidate['entities']:
            if e['id']==first:e[ai]=pa
            if e['id']==second:e[bi]=pb
        candidate['entities'].append(dict(id=identity,type='arc',layer=layer or a.get('layer','0'),
                                        cx=center[0],cy=center[1],radius=r,start_angle=start,end_angle=end))
        normalize(candidate)
        self.drawing=candidate

    def clear_annotations(self):
        self.drawing['entities']=[e for e in self.drawing['entities'] if e.get('layer','0')!='annotations']

    def entity_bounds(self, id):
        document=copy.deepcopy(self.drawing);document['entities']=[copy.deepcopy(self.get(id))]
        return bounds(normalize(document))

    def annotation_layer(self):
        if not any(l['name']=='annotations' for l in self.drawing['layers']):
            self.drawing['layers'].append(dict(name='annotations',color=4))

    def dim(self, id, x1, y1, x2, y2, offset=10, height=3):
        """Aligned dimension between explicit points; label is calculated, never supplied by the model."""
        x1,y1,x2,y2,offset,height=[self.num(v) for v in (x1,y1,x2,y2,offset,height)]
        length=math.hypot(x2-x1,y2-y1)
        if length<0.000001 or height<0.000001 or abs(offset)<height:
            raise DrawingError('dimension needs distinct points, positive text height, and |offset| >= height')
        self.annotation_layer();u=((x2-x1)/length,(y2-y1)/length);n=(-u[1],u[0]);sign=1 if offset>0 else -1
        a=[x1+n[0]*offset,y1+n[1]*offset];b=[x2+n[0]*offset,y2+n[1]*offset]
        self.line(id+'_line',*a,*b,layer='annotations')
        tick=max(height*.25,0.000001)
        for suffix,p,q in [('a',[x1,y1],a),('b',[x2,y2],b)]:
            self.line(id+'_ext_'+suffix,p[0]+n[0]*height*.3*sign,p[1]+n[1]*height*.3*sign,
                      q[0]+n[0]*height*.7*sign,q[1]+n[1]*height*.7*sign,layer='annotations')
            self.line(id+'_tick_'+suffix,q[0]-(u[0]+n[0])*tick,q[1]-(u[1]+n[1])*tick,
                      q[0]+(u[0]+n[0])*tick,q[1]+(u[1]+n[1])*tick,layer='annotations')
        value=format(length,'.12g')+' mm';angle=math.degrees(math.atan2(u[1],u[0]))
        if angle>90 or angle<-90:angle+=180
        text_u=(math.cos(math.radians(angle)),math.sin(math.radians(angle)))
        self.text(id+'_text',(a[0]+b[0])/2+n[0]*height*.6-text_u[0]*len(value)*height*.3,
                  (a[1]+b[1])/2+n[1]*height*.6-text_u[1]*len(value)*height*.3,value,height=height,rotation=angle,layer='annotations')

    def dim_width(self, source, offset=-12, height=3, id=None):
        x1,y1,x2,y2=self.entity_bounds(source)
        self.dim(id or source+'_width',x1,y1,x2,y1,offset,height)

    def dim_height(self, source, offset=12, height=3, id=None):
        x1,y1,x2,y2=self.entity_bounds(source)
        self.dim(id or source+'_height',x1,y1,x1,y2,offset,height)

    def dim_diameter(self, source, offset=6, height=3, id=None):
        e=self.get(source)
        if e['type']!='circle': raise DrawingError('dim_diameter requires a circle ID')
        offset,height=self.num(offset),self.num(height)
        if min(offset,height)<=0:raise DrawingError('diameter label offset and height must be positive')
        self.annotation_layer();identity=id or source+'_diameter';r=e['radius'];a=math.sqrt(.5)
        p=[e['cx']+r*a,e['cy']+r*a];q=[e['cx']+(r+offset)*a,e['cy']+(r+offset)*a];z=[q[0]+height*2,q[1]]
        self.polyline(identity+'_leader',[p,q,z],layer='annotations')
        value=format(2*r,'.12g')
        self.text(identity+'_text',z[0]+height*.3,z[1]+height*.3,'DIA '+value+' mm',height=height,layer='annotations')

    def compile(self, source):
        if not isinstance(source,str) or len(source.encode())>MAX_PROGRAM:raise DrawingError('CAD program exceeds 64 KiB')
        try:tree=ast.parse(source,mode='exec')
        except (SyntaxError,RecursionError,MemoryError) as error:
            line=getattr(error,'lineno','?')
            hint=''
            if isinstance(error,SyntaxError) and '//' in (error.text or ''):
                hint=': // comments are not supported; use # for comments (each CAD call must stand on its own)'
            raise DrawingError('program syntax error near line '+str(line)+hint) from error
        if sum(1 for _ in ast.walk(tree))>15000 or len(tree.body)>MAX_CALLS:raise DrawingError('CAD program complexity limit exceeded')
        for statement in tree.body:
            try:
                if isinstance(statement,ast.Assign) and len(statement.targets)==1 and isinstance(statement.targets[0],ast.Name):
                    if len(self.variables)>=128:raise DrawingError('variable limit exceeded')
                    self.variables[statement.targets[0].id]=self.num(self.expression(statement.value))
                elif isinstance(statement,ast.Expr) and isinstance(statement.value,ast.Call):
                    call=statement.value
                    if not isinstance(call.func,ast.Name) or call.func.id not in self.commands:raise DrawingError('unknown CAD command')
                    if any(k.arg is None for k in call.keywords):raise DrawingError('keyword expansion is not allowed')
                    if len({k.arg for k in call.keywords})!=len(call.keywords):raise DrawingError('duplicate keyword argument')
                    args=[self.expression(v) for v in call.args];kwargs={k.arg:self.expression(k.value) for k in call.keywords}
                    fn=self.commands[call.func.id]
                    try:inspect.signature(fn).bind(*args,**kwargs)
                    except TypeError as error:raise DrawingError(f'{call.func.id}: {error}') from error
                    fn(*args,**kwargs)
                    if self.drawing['entities']:normalize(self.drawing)
                else:raise DrawingError('only numeric assignments and named CAD calls are allowed; no imports, loops or Python statements')
            except (DrawingError,ValueError,TypeError,KeyError,OverflowError) as error:
                raise DrawingError(f'program line {statement.lineno}: {error}') from error
        normalize(self.drawing)
        return self.drawing


def compile_program(source,base=None):
    return Program(base).compile(source)
