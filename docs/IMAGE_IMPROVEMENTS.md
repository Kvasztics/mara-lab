# Image workspace improvements

## Deploy to an existing installation

Apply the patch with `git apply --check` first. The PHP controller, template,
JavaScript and both language files must be updated together. No SQL migration or
new PHP extension is required. The installer already creates var/log. On an older
installation prepare it with the web-server account:

```bash
sudo install -d -o www-data -g www-data -m 0750 /var/www/html/maralab/var/log
```

Reload the Image page with Ctrl+F5. The existing GPU service configuration remains
unchanged. No model is unloaded or service restarted automatically.

## Settings log

The Settings tab shows the signed-in user's most recent application events,
including start, completion, validation failure, transport failure and safe backend
HTTP errors. Refresh explicitly or reopen the tab. It uses private per-user files
`var/log/image-user_ID.jsonl`, bounded at approximately 2 MB, and returns at most
100 recent events. The last approximately 250 KB is inspected on reads. No clear
endpoint or access to another user's file is exposed. Rendering uses textContent.

Prompts, reference images, full request bodies and full backend replies are not
stored. The JSON error/message/detail string fields are bounded and scrubbed;
other response fields and HTML error pages are not logged. HTTP status remains
visible. This is an application log, not a systemd journal viewer. An engine error
printed only in its journal cannot automatically appear here. If the HTTP error
reports an out-of-memory condition, the UI gives a translated GPU-memory message;
otherwise it points to this application log without guessing the cause.

## Editing dimensions

Qwen reference editing and text generation share the nine original presets:
512x512, 768x768, 1024x1024, 992x992, 1152x864, 832x1216, 1216x832,
1024x576 and 576x1024. Qwen additionally exposes a native high-resolution group:
1536x1536, 2048x2048, 2048x1536, 1536x2048, 2048x1152 and 1152x2048.
The selected dimensions are passed directly to the image server, without
upscaling. The existing browser canvas center-crop/resize normalizes a
reference to the selected output dimensions; the existing 10 MiB input limit
still applies, including after canvas encoding.

The shared preset table governs rendering and Qwen reference validation.
Both backends retain their previous 256–1536 pixel custom text-size API range
(in multiples of 32); only the listed Qwen presets extend that range. Forge's
dropdown is unchanged. The UI remembers sizes independently when switching
backends. Available VRAM, RAM and request timeouts can still limit larger
sizes, particularly reference editing. Try one image at 5 steps first.
Do not equate a selectable size with a tested GPU configuration.

## Qwen RNG and VAE tiling

The local Qwen server settings expose Automatic, CUDA, CPU and std_default RNG
choices. As with other launch settings, applying a changed RNG requires the next
manual server start. RNG does not move diffusion computation to the CPU.
Existing managed launchers need the root-only upgrade documented in
install/README.md; no service is restarted during the migration.

The Qwen generation tab exposes an independent VAE tiling switch and square
128, 256, 384 or 512 image-pixel tile sizes (256 default). Enabled and disabled
values are sent with each UI generation/edit, including sequential batches.
The server receives the validated `vae_tiling_params` native JSON through the
SDAPI `sd_cpp_extra_args` prompt extension; the server parses and removes the
extension before conditioning. Ordinary old API clients which omit the VAE
fields still use the server defaults. The controls are unavailable for Forge.
A manually supplied extension block is rejected when using these VAE controls
rather than silently merging or overriding it. No restart is required for VAE
changes. Real GPU memory use, quality and processing time depend on the model
and tile size; test with one image first.

## Qwen native transparent background (RGBA)

The Qwen-only generation switch wraps the user's prompt in the model's recommended
RGBA/transparency framing on the server. It does not change the prompt textarea,
require a server restart, or send an unsupported color_format parameter to
sd-server. Both text generation and reference editing use the same framing,
including sequential batches and optional VAE tiling. Switching off leaves the
user's prompt unchanged, so manual transparency prompts continue working.

The model decides the alpha values; enabling the switch is a request for real
transparency, not a guarantee or a post-processing background removal step.
A checkerboard behind preview and thumbnail pixels makes transparency visible.
It is CSS only, and does not change the image or its background on disk.

The existing reference canvas encodes PNG with alpha, and the backend saves
native PNG bytes unchanged. The RGBA storage fixture checks actual transparent
and opaque pixels survive the input and persistence paths. Use a simple
isolated object/sticker prompt for the first generation, and check the actual
PNG alpha channel if the model appears to have drawn a background.

## Gallery selection

A keyboard-accessible select icon sits alongside the existing information/delete
icons. Selection shows a count, Delete and Download ZIP buttons beside Refresh.
Selection survives refresh for still-visible items. The gallery currently lists
its existing maximum of 100 recent images; this change does not add pagination.

Deletion asks for confirmation with the selected count. It uses the existing
per-user, CSRF-protected delete endpoint sequentially, continues after individual
failures and reports counts. Failed items remain selected. It is not an atomic
all-or-nothing transaction. Completed deletions also clear stale thumbnails and
preview references.

A single authenticated, CSRF-protected request builds one stored ZIP for download.
No php-zip extension is needed. Only valid generated filenames inside the current
user gallery are accepted; symlinks, traversal, missing files and more than 100
entries are rejected. The uncompressed total is limited to 512 MiB. The archive is
built in a temporary file before response headers; it is closed/deleted afterwards.
The browser receives it as a blob and downloads mara-images.zip. Space for the
archive is required in PHP's temporary directory. For huge batches browser memory
and server/proxy timeouts can still be limiting; choose a smaller selection.

## Qwen 1 / 2 / 4 images

The Image UI sends sequential one-image requests rather than depending on native
sd-server batch support. Each request uses the configured backend generation timeout and the existing
web-server timeout (which must be configured separately on older installations). No request spans an entire four-image batch. The page must
remain open; there is no background queue or reload recovery. Existing per-request
backend locks prevent simultaneous generation on the same server, but another
client may acquire the backend between images. A busy/error result stops remaining
images and keeps completed images saved and visible.

Explicit seeds increase by one per image (wrapping in the allowed signed-int range).
Seed -1 remains independent random generation. Last seed shows the batch's first
explicit seed; random resolved engine seeds are not invented. Progress is scaled
across the sequence. Each reference edit uses the original selected reference,
not the previous generated output. Forge retains its native 1/2/4/6 controls.

No chat-model VRAM is released automatically. The Qwen service --offload-to-cpu
and --max-vram configuration may help, but spare VRAM must be available before
reference VAE encoding. Native Qwen multi-image requests remain disallowed in the
PHP endpoint: batching is orchestrated by the UI and each request requests one.

## Qwen ordered multi-image references

In Qwen image-to-image mode, add up to four PNG, JPEG or WebP references from
files or from the current preview. Reorder or remove them; click a thumbnail to
inspect a separate preview. The prompt may refer to them by position as
`<image1>`, `<image2>`, etc. A nonempty reference list is the sole source of
references. An empty list retains the original single-preview editing behavior.
The list lives in the page, not the gallery or server, and survives generation
and backend switching but not page reload. Forge continues to use one image.

As in the existing single-reference path, the browser center-crops/scales
each image to the selected output dimensions, preserving PNG alpha. The server
receives ordered `extra_images` with `ref_image_args=resize_before_vae=false`.
The original files are untouched. A future crop tool may allow explicit framing.
The encoded request has the same overall input budget as the previous single
image: 10 MiB decoded, at most 14 MiB encoded. Both client and API validate
the ordered list; sequential batches reuse exactly the same references.
Multiple references increase model memory use; start at 512 or 768 pixels with
two references and increase cautiously. No service restart is needed.

## Browser-side crop editor

The main preview (uploaded, generated or selected from the gallery) and each
Qwen reference card have a Crop image button. The editor uses HTML Canvas and
a native modal dialog, without external libraries or server-side crop requests. Drag a new
rectangle, move a selection or drag its corners; X/Y/width/height are also
editable in source-image pixels. Free selection is the default. Choose a fixed
ratio, including the current generation ratio, to reset to the largest
centered matching region. Ratios snap to integral pixel units where possible.

Apply exports only the selected source pixels as a PNG with its alpha channel,
not the canvas overlays. The original on-disk image is never overwritten.
A crop replaces the current working preview, or the chosen reference entry
and its separate inspection preview; other entries and their order remain
unchanged. Cancel leaves every image unchanged. The existing per-image size
and dimension limits apply, and a failed export leaves the editor open for a
smaller selection. The crop is local to the page unless downloaded. It does
not change generation dimensions; matching the generation aspect ratio avoids
any further automatic center-cropping in Qwen. No GPU or service restart is
needed for cropping.

## Qwen visual annotation (visual prompting)

The Qwen preview and each explicit reference have a Visual annotation button.
The editor offers brush, ellipse, rectangle, arrow, eraser and text, six color
swatches plus a custom color, line width (1–40 source pixels), opacity (10–100%),
filled shapes and adjustable text size. The eraser is always full-strength; it
uses destination-out on the annotation layer only, never on the base image.
Undo/redo (including Ctrl/Cmd+Z and redo), clear and a preview-only visibility
toggle are available. Cancel discards this session's changes.

Vector operations use source pixel coordinates even when the preview is scaled.
The committed overlay is cached separately from the original and the active
stroke is rendered on a scratch layer. History uses shared operation snapshots
(up to 80 states, 120 active operations and bounded stroke point counts).
On Apply, the full-resolution marks are composited onto the original, exported
as a PNG with alpha, and replace only the chosen working preview/reference.
The original file is not overwritten. The editor retains the original blob
and editable history for the lifetime of the working copy; reopening allows
undo, erase, clear or further drawing on that original. A copied preview has
independent future edits. Cropping an annotated copy intentionally flattens
its existing marks into the new crop base (the crop dialog warns about this).
The main preview and explicit reference list remain independent: edit the card
directly when the list is nonempty.

For Qwen these are visible visual instructions rather than an inpainting mask.
Explain the intended change and ask the model to remove annotations from the
output. Model adherence is not deterministic. The existing per-image and
aggregate reference limits still apply. For best framing, set the crop to the
generation aspect ratio before marking. No backend/server change is required;
there is no server-side annotation action. A future Forge mask editor can
reuse the layer renderer without compositing annotations into the source.

## Verification

```bash
php tests/image/diagnostics_archive.php
php tests/image/sizes_api.php
php tests/image/rgba_storage.php
php tests/image/render.php > /tmp/mara-image-ui.html
# With jsdom installed in your test environment:
node tests/image/ui.cjs /tmp/mara-image-ui.html
node tests/image/multi_reference_ui.cjs /tmp/mara-image-ui.html
node tests/image/crop_ui.cjs /tmp/mara-image-ui.html
node tests/image/mark_ui.cjs /tmp/mara-image-ui.html
```

The first test emits JSON including a tiny base64 ZIP fixture, which can be opened
with Python zipfile to verify CRC and exact binary contents. Tests cover private
log isolation, filtering, memory classification, filename/symlink rejection,
rendered PHP templates and language strings, common editing sizes, Qwen sequential
requests and seed increments, preservation after partial failure, log refresh,
selection, ZIP request and CSRF-protected multi-delete. PHP 8.3 parsing and JS syntax
were also checked. PHP ran in a WebAssembly PHP runtime with mocked UI HTTP calls;
no real GPU, model server or production filesystem permissions were tested here.

Deployment smoke tests: trigger one ordinary and one edited image, inspect the
Settings log, request Qwen 2 images, test an intentional unavailable backend and
restore it, select two disposable gallery images to ZIP/download and then delete.
Try a new editing size at a conservative resolution before larger presets.
