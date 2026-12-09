#!/usr/bin/env python3
"""Mara 2D drawing core: validated JSON -> DXF R12 + SVG. Standard library only."""
from __future__ import annotations
import argparse
import hashlib
import html
import json
import math
from pathlib import Path
import re
import sys

MAX_ENTITIES = 5000
MAX_POINTS = 20000
MAX_COORD = 1_000_000
MIN_SIZE = 0.000001
IDENTIFIER = re.compile(r"[A-Za-z0-9_-]{1,64}\Z")


class DrawingError(ValueError):
    """A user-facing drawing validation error."""


def number(value, name):
    if type(value) not in (int, float) or abs(value) > MAX_COORD or not math.isfinite(value):
        raise DrawingError(f"{name}: expected a finite number within +/-{MAX_COORD}")
    return float(value)


def positive(value, name):
    value = number(value, name)
    if value < MIN_SIZE:
        raise DrawingError(f"{name}: must be at least {MIN_SIZE}")
    return value


def point(value, name):
    if not isinstance(value, list) or len(value) != 2:
        raise DrawingError(f"{name}: expected [x, y]")
    return [number(v, name) for v in value]


def text(value, name, maximum=200):
    if not isinstance(value, str) or not value or len(value) > maximum:
        raise DrawingError(f"{name}: expected 1..{maximum} characters")
    if any(ord(c) < 32 or ord(c) == 127 for c in value) or '\\' in value:
        raise DrawingError(f"{name}: control characters and backslashes are not supported")
    try:
        value.encode('cp1250')
    except UnicodeEncodeError as error:
        raise DrawingError(f"{name}: DXF R12 text must be representable in Central European cp1250") from error
    return value


def keys(data, allowed, name):
    if not isinstance(data, dict):
        raise DrawingError(f"{name}: expected an object")
    unknown = set(data) - set(allowed)
    if unknown:
        raise DrawingError(f"{name}: unknown fields: {', '.join(sorted(unknown))}")


def normalize(source):
    """Validate the entire document before either exporter sees it."""
    keys(source, ['schema_version', 'units', 'title', 'layers', 'entities'], 'drawing')
    if type(source.get('schema_version')) is not int or source['schema_version'] != 1:
        raise DrawingError('schema_version must be 1')
    if source.get('units') != 'mm':
        raise DrawingError('units must be mm; 1 drawing unit = 1 millimetre')
    title = text(source.get('title', 'Mara CAD'), 'title')
    definitions = source.get('layers', [])
    if not isinstance(definitions, list) or len(definitions) > 64:
        raise DrawingError('layers: expected at most 64 layer definitions')
    layers = {'0': {'name': '0', 'color': 7}}
    for definition in definitions:
        keys(definition, ['name', 'color'], 'layer')
        name, color = definition.get('name'), definition.get('color', 7)
        if not isinstance(name, str) or not IDENTIFIER.fullmatch(name):
            raise DrawingError('layer name: use 1..64 ASCII letters, numbers, underscores or hyphens')
        if name.casefold() in {n.casefold() for n in layers} and name != '0':
            raise DrawingError(f'duplicate layer: {name}')
        if type(color) is not int or not 1 <= color <= 255:
            raise DrawingError('layer color: expected an AutoCAD color index from 1 to 255')
        layers[name] = {'name': name, 'color': color}
    items = source.get('entities')
    if not isinstance(items, list) or not 1 <= len(items) <= MAX_ENTITIES:
        raise DrawingError(f'entities: expected 1..{MAX_ENTITIES} items')
    entities, ids, vertex_count = [], set(), 0
    fields = {
        'line': ['start', 'end'],
        'polyline': ['points', 'closed'],
        'rectangle': ['x', 'y', 'width', 'height', 'rotation'],
        'circle': ['cx', 'cy', 'radius'],
        'arc': ['cx', 'cy', 'radius', 'start_angle', 'end_angle'],
        'text': ['x', 'y', 'text', 'height', 'rotation'],
    }
    for i, item in enumerate(items):
        if not isinstance(item, dict) or item.get('type') not in fields:
            raise DrawingError(f'entity {i}: unsupported type')
        kind = item['type']
        keys(item, ['id', 'type', 'layer', *fields[kind]], f'entity {i}')
        identity, layer = item.get('id'), item.get('layer', '0')
        if not isinstance(identity, str) or not IDENTIFIER.fullmatch(identity) or identity in ids:
            raise DrawingError(f'entity {i}: id must be unique, using 1..64 ASCII letters, numbers, _ or -')
        if not isinstance(layer, str) or layer not in layers:
            raise DrawingError(f'entity {identity}: unknown layer')
        ids.add(identity)
        e = {'id': identity, 'type': kind, 'layer': layer}
        if kind == 'line':
            e.update(start=point(item.get('start'), identity+'.start'), end=point(item.get('end'), identity+'.end'))
            if math.dist(e['start'], e['end']) < MIN_SIZE:
                raise DrawingError(identity+': line endpoints must differ')
        elif kind in ('rectangle', 'polyline'):
            if kind == 'rectangle':
                x, y = number(item.get('x'), identity+'.x'), number(item.get('y'), identity+'.y')
                w, h = positive(item.get('width'), identity+'.width'), positive(item.get('height'), identity+'.height')
                angle = math.radians(number(item.get('rotation', 0), identity+'.rotation') % 360)
                c, s = math.cos(angle), math.sin(angle)
                points = [[x+a*c-b*s, y+a*s+b*c] for a,b in [(0,0),(w,0),(w,h),(0,h)]]
                closed = True
            else:
                points = item.get('points')
                if not isinstance(points, list) or not 2 <= len(points) <= MAX_POINTS:
                    raise DrawingError(identity+': points must contain 2..20000 coordinates')
                points = [point(p, identity+'.points') for p in points]
                closed = item.get('closed', False)
                if type(closed) is not bool:
                    raise DrawingError(identity+': closed must be boolean')
                if closed and points[0] == points[-1]:
                    points = points[:-1]
            if len(points) < (3 if closed else 2):
                raise DrawingError(identity+': insufficient vertices')
            edges = list(zip(points, points[1:])) + ([(points[-1],points[0])] if closed else [])
            if any(math.dist(a,b) < MIN_SIZE for a,b in edges):
                raise DrawingError(identity+': consecutive vertices must differ')
            if closed and abs(sum(a[0]*b[1]-b[0]*a[1] for a,b in edges)) < MIN_SIZE**2:
                raise DrawingError(identity+': closed contour has zero signed area')
            vertex_count += len(points)
            e.update(type='polyline', points=points, closed=closed)
        elif kind in ('circle', 'arc'):
            e.update(cx=number(item.get('cx'), identity+'.cx'), cy=number(item.get('cy'), identity+'.cy'),
                     radius=positive(item.get('radius'), identity+'.radius'))
            if kind == 'arc':
                start = number(item.get('start_angle'), identity+'.start_angle') % 360
                end = number(item.get('end_angle'), identity+'.end_angle') % 360
                if abs((end-start) % 360) < 1e-9:
                    raise DrawingError(identity+': zero/full-circle arc is ambiguous; use circle')
                e.update(start_angle=start, end_angle=end)
        elif kind == 'text':
            e.update(x=number(item.get('x'), identity+'.x'), y=number(item.get('y'), identity+'.y'),
                     text=text(item.get('text'), identity+'.text'), height=positive(item.get('height'), identity+'.height'),
                     rotation=number(item.get('rotation',0), identity+'.rotation') % 360)
        if vertex_count > MAX_POINTS:
            raise DrawingError('too many total polyline vertices')
        entities.append(e)
    drawing = dict(schema_version=1, units='mm', title=title, layers=list(layers.values()), entities=entities)
    box = bounds(drawing)
    if any(abs(v) > MAX_COORD for v in box):
        raise DrawingError('resulting geometry/text bounds exceed coordinate limits')
    return drawing


def arc_point(e, angle):
    a = math.radians(angle)
    return [e['cx']+e['radius']*math.cos(a), e['cy']+e['radius']*math.sin(a)]


def extent_points(e):
    kind = e['type']
    if kind == 'line':
        return [e['start'],e['end']]
    if kind == 'polyline':
        return e['points']
    if kind == 'circle':
        return [[e['cx']-e['radius'],e['cy']-e['radius']], [e['cx']+e['radius'],e['cy']+e['radius']]]
    if kind == 'arc':
        sweep = (e['end_angle']-e['start_angle']) % 360
        angles = [e['start_angle'],e['end_angle']]
        angles += [a for a in (0,90,180,270) if (a-e['start_angle']) % 360 <= sweep]
        return [arc_point(e,a) for a in angles]
    # Text extents are deliberately conservative: CAD and SVG use different fonts.
    h, width = e['height'], len(e['text'])*e['height']
    a = math.radians(e['rotation']); c,s = math.cos(a),math.sin(a)
    return [[e['x']+x*c-y*s,e['y']+x*s+y*c] for x,y in [(0,-h*.3),(width,-h*.3),(width,h),(0,h)]]


def bounds(drawing):
    points = [p for e in drawing['entities'] for p in extent_points(e)]
    return [min(p[0] for p in points),min(p[1] for p in points),max(p[0] for p in points),max(p[1] for p in points)]


def fmt(value):
    if isinstance(value, str):
        return value
    # Keep tiny valid geometry non-zero; dot decimal independent of locale.
    return format(float(value), '.15g') if isinstance(value,float) else str(value)


def dxf_bytes(drawing):
    """Write our supported subset of text DXF R12, independent of any CAD package."""
    tags = []
    def emit(*pairs):
        for code,value in pairs:
            tags.extend((str(code),fmt(value)))
    emit((999,'Mara CAD: 1 drawing unit = 1 mm. Import as millimetres.'),
         (0,'SECTION'),(2,'HEADER'),(9,'$ACADVER'),(1,'AC1009'),
         (9,'$DWGCODEPAGE'),(3,'ANSI_1250'),(9,'$LUNITS'),(70,2),(9,'$LUPREC'),(70,4),
         (0,'ENDSEC'))
    emit((0,'SECTION'),(2,'TABLES'),(0,'TABLE'),(2,'LTYPE'),(70,1),
         (0,'LTYPE'),(2,'CONTINUOUS'),(70,0),(3,'Solid line'),(72,65),(73,0),(40,0),(0,'ENDTAB'))
    emit((0,'TABLE'),(2,'LAYER'),(70,len(drawing['layers'])))
    for layer in drawing['layers']:
        emit((0,'LAYER'),(2,layer['name']),(70,0),(62,layer['color']),(6,'CONTINUOUS'))
    emit((0,'ENDTAB'),(0,'TABLE'),(2,'STYLE'),(70,1),(0,'STYLE'),(2,'STANDARD'),
         (70,0),(40,0),(41,1),(50,0),(71,0),(42,2.5),(3,'txt'),(4,''),(0,'ENDTAB'),(0,'ENDSEC'),
         (0,'SECTION'),(2,'BLOCKS'),(0,'ENDSEC'),(0,'SECTION'),(2,'ENTITIES'))
    for e in drawing['entities']:
        kind, layer = e['type'], e['layer']
        if kind == 'line':
            emit((0,'LINE'),(8,layer),(10,e['start'][0]),(20,e['start'][1]),(30,0),
                 (11,e['end'][0]),(21,e['end'][1]),(31,0))
        elif kind == 'polyline':
            emit((0,'POLYLINE'),(8,layer),(66,1),(10,0),(20,0),(30,0),(70,1 if e['closed'] else 0))
            for x,y in e['points']:
                emit((0,'VERTEX'),(8,layer),(10,x),(20,y),(30,0),(70,0))
            emit((0,'SEQEND'),(8,layer))
        elif kind in ('circle','arc'):
            emit((0,kind.upper()),(8,layer),(10,e['cx']),(20,e['cy']),(30,0),(40,e['radius']))
            if kind == 'arc':
                emit((50,e['start_angle']),(51,e['end_angle']))
        elif kind == 'text':
            emit((0,'TEXT'),(8,layer),(10,e['x']),(20,e['y']),(30,0),(40,e['height']),
                 (1,e['text']),(50,e['rotation']),(7,'STANDARD'))
    emit((0,'ENDSEC'),(0,'EOF'))
    return ('\r\n'.join(tags)+'\r\n').encode('cp1250')


SVG_COLORS = {1:'#cf3030',2:'#9a7600',3:'#17834c',4:'#087f8c',5:'#3266c9',6:'#a040a0',7:'#25303a',8:'#77838d',9:'#969fa7'}


def svg_text(drawing):
    xmin,ymin,xmax,ymax = bounds(drawing)
    w,h = max(xmax-xmin,1),max(ymax-ymin,1)
    pad = max(w,h)*.06+1
    view = ' '.join(fmt(v) for v in [xmin-pad,-ymax-pad,w+2*pad,h+2*pad])
    esc = lambda s: html.escape(str(s),quote=True)
    lines = [f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="{view}" role="img" aria-labelledby="cad-title">',
             f'<title id="cad-title">{esc(drawing["title"])} — 1 unit = 1 mm</title>',
             f'<rect x="{fmt(xmin-pad)}" y="{fmt(-ymax-pad)}" width="{fmt(w+2*pad)}" height="{fmt(h+2*pad)}" fill="white"/>']
    for layer in drawing['layers']:
        color = SVG_COLORS.get(layer['color'],'#526573')
        lines.append(f'<g id="layer-{esc(layer["name"])}" data-layer="{esc(layer["name"])}" stroke="{color}" fill="none" stroke-width="1.2" stroke-linejoin="round" stroke-linecap="round">')
        for e in drawing['entities']:
            if e['layer'] != layer['name']:
                continue
            common = f'id="entity-{esc(e["id"])}" vector-effect="non-scaling-stroke"'
            kind = e['type']
            if kind == 'line':
                a,b = e['start'],e['end']
                shape = f'<line {common} x1="{fmt(a[0])}" y1="{fmt(-a[1])}" x2="{fmt(b[0])}" y2="{fmt(-b[1])}"/>'
            elif kind == 'polyline':
                tag = 'polygon' if e['closed'] else 'polyline'
                points = ' '.join(f'{fmt(x)},{fmt(-y)}' for x,y in e['points'])
                shape = f'<{tag} {common} points="{points}"/>'
            elif kind == 'circle':
                shape = f'<circle {common} cx="{fmt(e["cx"])}" cy="{fmt(-e["cy"])}" r="{fmt(e["radius"])}"/>'
            elif kind == 'arc':
                a,b = arc_point(e,e['start_angle']),arc_point(e,e['end_angle'])
                large = int((e['end_angle']-e['start_angle']) % 360 > 180)
                path = f'M {fmt(a[0])} {fmt(-a[1])} A {fmt(e["radius"])} {fmt(e["radius"])} 0 {large} 0 {fmt(b[0])} {fmt(-b[1])}'
                shape = f'<path {common} d="{path}"/>'
            else:
                x,y = fmt(e['x']),fmt(-e['y'])
                shape = f'<text id="entity-{esc(e["id"])}" x="{x}" y="{y}" font-family="monospace" font-size="{fmt(e["height"])}" fill="{color}" stroke="none" transform="rotate({fmt(-e["rotation"])} {x} {y})">{esc(e["text"])}</text>'
            lines.append(shape)
        lines.append('</g>')
    lines.append('</svg>')
    return '\n'.join(lines)+'\n'



def html_preview(drawing, svg):
    title = html.escape(drawing['title'],quote=True)
    layers = ''.join('<label><input type="checkbox" checked data-layer="'+html.escape(layer['name'],quote=True)+'"> '+html.escape(layer['name'])+'</label>' for layer in drawing['layers'])
    page = r"""<!doctype html>
<html lang="hu"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>__TITLE__</title>
<style>
*{box-sizing:border-box}body{margin:0;font:14px 'Segoe UI',Arial,sans-serif;background:#10171e;color:#e6edf3}header{display:flex;align-items:center;flex-wrap:wrap;gap:12px;padding:12px 18px;border-bottom:1px solid #33414c}strong{color:#71d4bd}button,select{font:inherit;padding:6px 12px;border:1px solid #425363;border-radius:6px;background:#243240;color:#e6edf3;cursor:pointer}main{display:flex;height:calc(100vh - 110px);min-height:300px}aside{width:170px;flex-shrink:0;padding:16px;overflow:auto}aside label{display:block;margin:12px 0;overflow-wrap:anywhere}#viewport{flex:1;min-width:0;background:white;overflow:hidden}#viewport>svg{display:block;width:100%;height:100%;touch-action:none;cursor:grab}#viewport>svg.dragging{cursor:grabbing}footer{font-size:12px;color:#b7c8d4;padding:10px 18px;line-height:1.5}#help{margin-left:auto;color:#b7c8d4}@media(max-width:600px){aside{width:110px;padding:8px}#help{display:none}}
</style>
<header><strong>__TITLE__</strong><span>1 unit = 1 mm</span><button id="fit" data-i18n="fit">Rajzra igazítás</button><select id="language" aria-label="Language"><option value="hu">Magyar</option><option value="en">English</option></select><span id="help" data-i18n="help">Görgő: nagyítás · húzás: mozgatás</span></header>
<main><aside><b data-i18n="layers">Rétegek</b>__LAYERS__</aside><div id="viewport">__SVG__</div></main>
<footer data-i18n="note">Saját JSON-ból készült előnézet. A DXF-et milliméterben nyisd meg. A feliratok betűképe CAD-programonként eltérhet.</footer>
<script>
'use strict';
const svg=document.querySelector('#viewport>svg');
const initial=svg.getAttribute('viewBox').trim().split(/\s+/).map(Number);
function box(){const b=svg.viewBox.baseVal;return [b.x,b.y,b.width,b.height];}
function setBox(b){svg.setAttribute('viewBox',b.join(' '));}
function world(event){const p=svg.createSVGPoint();p.x=event.clientX;p.y=event.clientY;return p.matrixTransform(svg.getScreenCTM().inverse());}
document.getElementById('fit').addEventListener('click',()=>setBox(initial));
svg.addEventListener('wheel',event=>{event.preventDefault();const p=world(event),b=box();const factor=Math.exp(Math.max(-2,Math.min(2,event.deltaY*.0015)));const width=Math.max(initial[2]*.0001,Math.min(initial[2]*1000,b[2]*factor));const scale=width/b[2];setBox([p.x+(b[0]-p.x)*scale,p.y+(b[1]-p.y)*scale,width,b[3]*scale]);},{passive:false});
let drag=null;
svg.addEventListener('pointerdown',event=>{if(event.button!==0)return;drag={id:event.pointerId,point:world(event)};svg.setPointerCapture(event.pointerId);svg.classList.add('dragging');});
svg.addEventListener('pointermove',event=>{if(!drag||event.pointerId!==drag.id)return;const p=world(event),b=box();setBox([b[0]+drag.point.x-p.x,b[1]+drag.point.y-p.y,b[2],b[3]]);});
function stop(){drag=null;svg.classList.remove('dragging');}
svg.addEventListener('pointerup',stop);svg.addEventListener('pointercancel',stop);svg.addEventListener('lostpointercapture',stop);
document.querySelectorAll('[data-layer][type=checkbox]').forEach(input=>input.addEventListener('change',()=>{document.getElementById('layer-'+input.dataset.layer).style.display=input.checked?'':'none';}));
const labels={hu:{fit:'Rajzra igazítás',help:'Görgő: nagyítás · húzás: mozgatás',layers:'Rétegek',note:'Saját JSON-ból készült előnézet. A DXF-et milliméterben nyisd meg. A feliratok betűképe CAD-programonként eltérhet.'},en:{fit:'Fit drawing',help:'Wheel: zoom · drag: pan',layers:'Layers',note:'Preview from our own JSON. Open the DXF in millimetres. Text appearance may differ between CAD applications.'}};
const language=document.getElementById('language');language.addEventListener('change',()=>{document.documentElement.lang=language.value;document.querySelectorAll('[data-i18n]').forEach(node=>node.textContent=labels[language.value][node.dataset.i18n]);});
</script></html>"""
    replacements = {'__TITLE__':title,'__LAYERS__':layers,'__SVG__':svg}
    return re.sub(r'__TITLE__|__LAYERS__|__SVG__',lambda match:replacements[match.group()],page)


def load_json(path):
    if path.stat().st_size > 2_000_000:
        raise DrawingError('JSON input exceeds 2 MB')
    def no_duplicates(pairs):
        result = {}
        for key,value in pairs:
            if key in result:
                raise DrawingError('duplicate JSON field: '+key)
            result[key] = value
        return result
    return json.loads(path.read_text(encoding='utf-8'),object_pairs_hook=no_duplicates)


def generate(source, output, overwrite=False):
    drawing = normalize(source)
    output = Path(output)
    if not output.name or not output.parent.is_dir():
        raise DrawingError('output parent directory must already exist')
    data = dxf_bytes(drawing)
    svg = svg_text(drawing)
    canonical = json.dumps(drawing,ensure_ascii=False,indent=2)+'\n'
    original = json.dumps(source,ensure_ascii=False,indent=2)+'\n'
    report = dict(schema_version=1, units='mm', dxf_version='R12 / AC1009',
                  entity_count=len(drawing['entities']),bounds_mm=bounds(drawing),
                  geometry_sha256=hashlib.sha256(canonical.encode()).hexdigest(),
                  notes=['Import DXF as millimetres: R12 does not encode modern INSUNITS metadata.',
                         'SVG text/font appearance and text bounds are approximate.',
                         'No constraint solver, native dimension entities, self-intersection or manufacturing validation.'])
    payloads = {'.dxf':data,'.svg':svg.encode(),'.html':html_preview(drawing,svg).encode(),'.drawing.json':original.encode(),'.report.json':(json.dumps(report,ensure_ascii=False,indent=2)+'\n').encode()}
    destinations = {suffix:Path(str(output)+suffix) for suffix in payloads}
    if any(p.is_symlink() for p in destinations.values()):
        raise DrawingError('refusing to write through a symbolic link')
    if not overwrite and any(p.exists() for p in destinations.values()):
        raise DrawingError('output exists; choose a new prefix or explicitly use --overwrite')
    # Compute and validate every output before touching the filesystem.
    written = []
    try:
        for suffix,payload in payloads.items():
            target = destinations[suffix]
            if target.is_symlink():
                raise DrawingError('refusing to write through a symbolic link')
            with target.open('wb' if overwrite else 'xb') as file:
                file.write(payload)
            written.append(target)
    except Exception:
        # Existing files are never removed on failed explicit overwrites.
        if not overwrite:
            for p in written:
                p.unlink(missing_ok=True)
        raise
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('input',type=Path,help='UTF-8 drawing JSON')
    parser.add_argument('--output',type=Path,help='output prefix (without extension)')
    parser.add_argument('--check',action='store_true',help='validate only; write no files')
    parser.add_argument('--overwrite',action='store_true',help='explicitly replace existing output files')
    parser.add_argument('--program',action='store_true',help='parse the restricted CAD call language instead of drawing JSON')
    parser.add_argument('--base',type=Path,help='optional drawing JSON base for --program')
    args = parser.parse_args()
    try:
        if args.program:
            from program import compile_program, MAX_PROGRAM
            if args.input.stat().st_size>MAX_PROGRAM:
                raise DrawingError('CAD program exceeds 64 KiB')
            source=compile_program(args.input.read_text(encoding='utf-8'),load_json(args.base) if args.base else None)
        else:
            if args.base: raise DrawingError('--base requires --program')
            source = load_json(args.input)
        if args.check:
            drawing = normalize(source)
            dxf_bytes(drawing); svg_text(drawing)
            print(json.dumps({'valid':True,'entities':len(drawing['entities']),'units':'mm','bounds_mm':bounds(drawing)}))
        else:
            if args.output is None:
                raise DrawingError('--output is required unless --check is used')
            print(json.dumps(generate(source,args.output,args.overwrite),ensure_ascii=False,indent=2))
    except (OSError,ValueError,TypeError,OverflowError) as error:
        print('Mara CAD: '+str(error),file=sys.stderr)
        return 2
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
