# Mara CAD core — first standalone 2D prototype

This is original Mara code. The runtime uses Python 3.10+ and its standard library only. No AutoCAD, Fusion, MCP server, external CAD model, JavaScript package, ezdxf or external fonts are required to generate files. It is not connected to the chat/tool system yet.

## Run

From the Mara repository root:

```bash
mkdir -p var/cad-demo
python3 core/cad/drawing.py examples/cad/plate.json --output var/cad-demo/plate
```

Validate without creating files:

```bash
python3 core/cad/drawing.py examples/cad/plate.json --check
```

Outputs:

- `plate.dxf`: our own text DXF R12 / AC1009 export (Central European cp1250 encoding).
- `plate.svg`: our own vector preview from the same validated geometry.
- `plate.html`: self-contained browser preview with wheel zoom, drag pan, fit drawing, layer toggles and Hungarian/English labels. Open locally; no server needed.
- `plate.drawing.json`: original validated drawing input, retaining rectangle width/height and IDs for future editing.
- `plate.report.json`: geometry bounds, entity count, geometry checksum and limitations.

Existing outputs are protected by default. Pick a different output prefix, or explicitly pass `--overwrite`. Output directories must already exist. `--overwrite` replaces files individually, not as one filesystem transaction. Input is limited to 2 MB; drawing limits are 5,000 entities and 20,000 polyline vertices.

## Units and the first compatibility check

**One drawing unit is one millimetre. Import/open the DXF as millimetres.** R12 does not provide the modern INSUNITS unit declaration. LUNITS controls number formatting, not the physical unit. The HTML/SVG says millimetres because that is our source contract, not a guarantee that an arbitrary receiving CAD program chooses the same units automatically.

The sample outer contour must measure **120 × 80 mm**, with four circles of **diameter 6 mm**, whose centres are at `(10,10)`, `(110,10)`, `(10,70)`, `(110,70)`. All coordinates are in millimetres. The sample's guide lines extend beyond the plate, and its annotation text sits outside it; the overall drawing bounds are therefore larger than 120 × 80.

Sample dimension annotations are ordinary guide lines and text, **not native associative DIMENSION entities**. If geometry is changed, their supplied text is not updated automatically. These are the first compatibility questions to verify in the user's actual CAD program: physical scale, closed outer contour, circles, layer separation and Hungarian text display.

## Drawing schema

Root object: `schema_version: 1`, `units: "mm"`, optional `title`, optional `layers`, and nonempty `entities`. Each layer is `{ "name": "OUTLINE", "color": 7 }`, where color is an ACI index from 1 to 255. Layer `0` exists by default. Explicit layer names and entity IDs use 1–64 ASCII letters, digits, underscores or hyphens. Every entity ID is unique; each entity can specify `layer` (default `0`).

| Entity type | Fields |
| --- | --- |
| `line` | `start: [x,y]`, `end: [x,y]` |
| `polyline` | `points: [[x,y],...]`, `closed: true/false` (default false) |
| `rectangle` | `x`, `y`, positive `width`, positive `height`, optional `rotation` |
| `circle` | `cx`, `cy`, positive `radius` |
| `arc` | `cx`, `cy`, positive `radius`, `start_angle`, `end_angle` |
| `text` | `x`, `y`, `text`, positive `height`, optional `rotation` |

Angles are degrees, counterclockwise from positive X. An arc from 350° to 10° sweeps 20° through 0°. Equal start/end angles, including a requested full 360°, are rejected: use `circle` for full circles. A rectangle rotates around its `(x,y)` corner. Text uses its baseline-left insertion point; SVG and CAD fonts need not have identical metrics. SVG's downward Y-axis is handled by the exporter.

Coordinates are finite numbers within ±1,000,000; geometric extents must also fit in this range. Positive sizes must be at least 0.000001. Numeric strings, booleans as coordinates, unknown fields, duplicate IDs, unknown layers, repeated consecutive vertices and zero-length lines are rejected. Closed contours require at least three vertices and nonzero signed area. Validation covers the supported schema and elementary geometry, not all geometric consistency.

### Example

```json
{
  "schema_version": 1,
  "units": "mm",
  "entities": [
    {"id":"plate","type":"rectangle","x":0,"y":0,"width":120,"height":80},
    {"id":"hole","type":"circle","cx":10,"cy":10,"radius":3}
  ]
}
```

## Deliberate boundaries

- Only the above 2D subset; no general DXF import, DWG, blocks, hatches, splines, solid modelling or Boolean operations.
- A circle inside a contour represents a drawn hole outline; it is not a 3D subtraction operation.
- No constraint solver, associative dimensions, collision/self-intersection analysis, CAM or manufacturing certification.
- Text: single line, up to 200 characters, cp1250 (including Hungarian accented letters). Unsupported characters, line breaks and backslashes fail clearly. DXF TEXT control sequences are not an intended input feature.
- All entities are at Z=0. Text styles/fonts can differ between CAD applications.
- SVG maps common ACI colors 1–9 to readable preview colors. Other ACI colors use a fallback preview color; the DXF retains their actual index. Layers use continuous lines.
- Editing IDs, project revisions and chat tool integration follow after native CAD compatibility testing. No memory extraction is involved in the standalone prototype.

## Checks

```bash
python3 -m unittest discover -s tests -p cad_core.py -v
```

The core tests need no extra package. If ezdxf is available in the development environment, the independent DXF readback/audit test also runs; otherwise that one test is skipped. It is a development cross-check, not a runtime dependency. Readback success does not replace testing in the target CAD application.

Format references used for the independent implementation:

- Autodesk DXF entity and group-code documentation: https://help.autodesk.com/cloudhelp/2025/ENU/AutoCAD-DXF/files/GUID-FCEF5726-53AE-4C43-B4EA-C84EB8686A66.htm
- File structure/minimal R12 versus later versions: https://ezdxf.readthedocs.io/en/stable/dxfinternals/filestructure.html
- Encoding declarations: https://ezdxf.readthedocs.io/en/stable/dxfinternals/fileencoding.html

No source implementation from the referenced projects is bundled.
