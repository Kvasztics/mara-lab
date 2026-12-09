# create_cad chat integration

Requires the standalone `core/cad/drawing.py` core. Enable `create_cad` in a model's Capabilities / Tools list and save. A new model response can generate a fresh 2D drawing, render its SVG card and expose the full HTML preview, DXF and original JSON. The drawing IDs are stored in existing message metrics, so old responses do not regenerate files when loaded. There is no SQL migration.

Existing Ubuntu installation, once:

```bash
sudo install -d -o www-data -g www-data -m 0700 /var/www/html/maralab/var/cad
```

Fresh installs prepare this directory automatically. Runtime: `/usr/bin/python3`, `/usr/bin/timeout` and PHP `proc_open`. The Python standard library is enough. No model-generated code or shell command is executed: PHP starts the fixed drawing engine with an argument array, passing drawing JSON through a private file. Generation times out after 20 seconds (two-second forced-stop grace period).

Private storage: `var/cad/user_<authenticated-user-id>/<random-drawing-id>/`. It is ignored by Git and outside the public document root. Artifact downloads always use the signed-in user ID, never a model-supplied user/path. The authenticated route is `/main/cadfile/<id>/<html|svg|dxf|json|report>`. Preview pages have a sandboxed content policy; artifact responses clean output buffers before writing bytes.

Chat limits: up to 500 entities and 256 KiB source per call. Storage guard: 200 drawings or 100 MiB per user. No deletion UI yet; this prototype stores drawings until manually removed by their operator. The card can show up to six generated drawings in a response (the chat tool-round limit still applies). The current model output-token budget must be large enough for the chosen geometry: simple shapes need much less than complex plans.

The first version creates new drawings only. Editing previous drawings and importing existing DXFs remain separate future work. JSON source is retained for that purpose. Native CAD compatibility/unit testing is still open: DXF R12 must be imported in millimetres. Sample dimension text is not associative dimensioning or proof of manufacturing correctness.

Suggested prompt:

> Create a 120 x 80 mm rectangular plate outline with four diameter-6 mm holes. Each hole centre is 10 mm from its adjacent plate edges. Use create_cad, and put the outer contour and holes on separate layers. Do not add dimension annotations yet.

Checks:

```bash
python3 -m unittest discover -s tests -p cad_core.py -v
php tests/cad_artifacts.php
```

The artifact tests stub the authenticated user and use temporary private files. They check metadata, rendering/escaping, persisted IDs and user isolation without a database or live model. They do not exercise a real PHP-FPM request, actual proc_open under PHP-FPM, or model tool-choice behavior.

## CAD follow-up context

When create_cad is enabled, each request gets execution rules and the latest readable CAD source referenced by an assistant message's stored metrics in this owned conversation. The source is resolved through the authenticated user's private storage. Assistant prose claiming a completed operation is not treated as verified state. Short acceptances after a CAD offer are explicitly covered by the execution instructions.

Sources up to 8 KiB are supplied as JSON reference data. Larger sources get only metadata and an instruction to ask for missing essential information; this patch does not add a full-source retrieval tool. Context is added before rolling-history trimming, so it contributes to the system context budget. For modifications, create_cad is called again with a full revised document and produces a new card; previous cards stay unchanged.

This is context restoration and clearer prompting, not a guarantee of model compliance. It does not force CAD calls for ordinary questions or infer task intent through keyword matching.

## Nested tool argument serialization

The preferred argument is an object: `{"drawing":{"entities":[...]}}`. If a local tool serializer returns `drawing` as a string containing a valid JSON object, create_cad decodes it once before calling the engine. Limits and geometry validation remain unchanged. Invalid JSON, Markdown mixed into JSON syntax, scalar values and lists are rejected with a correction instruction. No malformed coordinates or unquoted field names are guessed or repaired automatically.

## Simpler general operation interface

See CAD_PROGRAM.md. When create_cad is enabled, cad_program is automatically offered as the preferred simpler tool. It uses the same private CAD artifact store, quotas, timeout and chat cards; no SQL migration or extra Python dependency is needed. The standalone JSON tool and old drawings remain supported.
