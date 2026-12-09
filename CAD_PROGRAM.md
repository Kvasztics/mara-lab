# CAD operation language

The `cad_program` tool accepts scalar program text rather than a nested drawing object. It is automatically available whenever `create_cad` is enabled; it may also be selected independently. The original JSON drawing tool remains available.

This is an original, restricted interpreter, not an execution environment for Python. Syntax resembles Python calls because that is familiar to code-trained language models. Python's AST parser reads the source; a whitelist dispatches declared CAD operations to our own geometry code. No `eval`, `exec`, imports, attribute access, filesystem functions, function definitions, loops or expression function calls are available. Numeric variables and + - * / are supported. String IDs, simple point lists and booleans are literal data.

## Example

```python
rect('plate', 0, 0, 120, 80)
circle('h1', 10, 10, diameter=6)
copy('h1', 'h2', dx=100)
copy('h1', 'h3', dy=60)
copy('h1', 'h4', dx=100, dy=60)
dim_width('plate')
dim_height('plate')
dim_diameter('h1')
```

Each operation is a named call in one program; no separate model round is needed per shape. The existing Python writer receives only the validated internal JSON produced by this interpreter. The normal DXF/SVG/HTML output and unit conventions remain unchanged. The engine does not require ezdxf at runtime.

## Operations

| Command | Meaning |
| --- | --- |
| `title(value)` | Drawing title |
| `layer(name,color=7)` | Create/update layer and select it for subsequent primitives |
| `rect(id,x,y,width,height,rotation=0,layer=...)` | Rectangle; rotation around its x,y corner |
| `circle(id,cx,cy,radius=...,layer=...)` | Circle; alternatively supply diameter, never both |
| `line(id,x1,y1,x2,y2,layer=...)` | Line |
| `arc(id,cx,cy,radius,start,end,layer=...)` | Counterclockwise arc in degrees |
| `text(id,x,y,value,height=3,rotation=0,layer=...)` | Single-line text |
| `polyline(id,points,closed=False,layer=...)` | Points as `[(x,y),...]`; closed polygon if requested |
| `copy(source,id,dx=0,dy=0)` | Translate a copy with a fresh ID |
| `move(id,dx=0,dy=0)` | Translate an existing object |
| `rotate(id,angle,cx=0,cy=0)` | Rotate around an explicit point, default world origin |
| `delete(id)` | Delete one object |
| `dim(id,x1,y1,x2,y2,offset=10,height=3)` | Calculated aligned distance and annotation geometry |
| `dim_width(source,offset=-12,height=3,id=...)` | Calculated horizontal bounding width |
| `dim_height(source,offset=12,height=3,id=...)` | Calculated vertical bounding height |
| `dim_diameter(circle_id,offset=6,height=3,id=...)` | Calculated diameter, leader and label |
| `clear_annotations()` | Remove all entities on the annotations layer before rebuilding dimensions |

Use single quotes for literal strings to simplify transport inside the outer tool-call JSON. Calls are separated by actual newlines or semicolons; Markdown fences are not part of the language. `rectangle` aliases `rect`. All distances are mm. Dimensions are ordinary lines, ticks and text, not native associative DIMENSION entities. Width/height helpers use axis-aligned bounds, not the local side lengths of rotated geometry; use explicit-point dim for an actual edge length. Text appearance remains font-dependent. Annotation IDs are deterministic: e.g. `plate_width_line`, `plate_width_text`.

## Follow-up changes

The tool accepts optional `base_id` with a real existing CAD artifact ID. The server resolves this ID only inside the authenticated user's private CAD storage and provides its original JSON as a base. The program then adds or changes objects by ID. The original source/artifacts stay unchanged; a successful call creates a new artifact/card.

For example, after creating the unannotated plate, supply its base_id and:

```python
dim_width('plate')
dim_height('plate')
dim_diameter('h1')
```

The original JSON and the operation program are downloadable. The program contains only this call's operations; reconstructing a revision independently also requires the base JSON. Geometry edits do not automatically update old annotations: rebuild them after editing. clear_annotations only clears the named annotations layer; it does not remove old manual labels on other layers.

## Limits and failures

Program size 64 KiB; at most 500 top-level statements, 15,000 AST nodes, 128 numeric variables, expression depth 20, and 500 output entities. CAD generation retains the existing 20-second process timeout. Syntax/validation errors return the operation line. Failed programs create no final drawing and never modify a base. Invalid requests, unknown references and unsupported commands fail rather than being guessed or repaired.

The geometry checker does not infer user intent, solve arbitrary geometric constraints, prove absence of contour intersections or certify manufacturing fitness. The model still has to choose suitable operations and dimensions. No CAD-specific training is claimed. This interface is not an implementation of the CAD-Llama/SPCC research system; its code-like intermediate representation is conceptual inspiration.

## Standalone checks

```bash
mkdir -p var/cad-demo
python3 core/cad/drawing.py examples/cad/operations.cad --program --output var/cad-demo/operations
python3 -m unittest discover -s tests -p 'cad_*.py' -v
php tests/cad_program_tool.php
php tests/cad_artifacts.php
```

For a standalone revision use `--program --base path/to/previous.drawing.json`. The source and base paths here are operator CLI arguments, not unrestricted model paths. Independent ezdxf auditing is development-only and skipped when not installed. PHP tests use stub/temp data; live PHP-FPM and model tests remain deployment checks.

## Line-line fillets

`fillet(first, second, radius, id=None, layer=None)` trims two existing `line`
objects at their unique shared endpoint and adds the smaller tangent arc.
It supports arbitrary non-collinear angles and either endpoint order. The
shared-point tolerance is 0.0000001 mm. Radius must be positive (at least
0.000001 mm) and leave both segments at least 0.000001 mm long. It does not
extend lines, round rect/polyline objects, or solve line-arc/arc-arc cases.
The new arc inherits the first line's layer unless `layer` is supplied.
Use a short explicit unique `id` if the combined source IDs would exceed
64 characters. All geometry is validated before the fillet is committed.
Existing dimension annotations are not associative: recreate affected
annotations after geometry changes. Other contour intersections are not
checked automatically.

Example: 100 x 60 mm rectangle with only its upper-right corner rounded R10:

```python
layer('geometry', color=7)
line('bottom', 0, 0, 100, 0)
line('right', 100, 0, 100, 60)
line('top', 100, 60, 0, 60)
line('left', 0, 60, 0, 0)
fillet('top', 'right', 10, id='corner_r10')
dim_width('bottom')
dim_height('left')
text('radius_label', 92, 52, 'R10', height=3, layer='annotations')
```

Comments use `#`, never `//`. Object references are quoted IDs, e.g.
`dim_width('bottom')`. CAD calls cannot be nested in point lists. With
`base_id`, existing geometry remains: `clear_annotations()` removes only
objects on the `annotations` layer. Delete an existing object before
reusing its ID. `layer()` selects the current layer, not just a definition;
select the geometry layer before creating geometry.

Verification: `python3 -m unittest discover -s tests -p 'cad_*.py' -v`.
