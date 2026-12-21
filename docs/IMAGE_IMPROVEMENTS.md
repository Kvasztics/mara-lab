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

Qwen reference editing now offers the same nine presets as text generation:
512x512, 768x768, 1024x1024, 992x992, 1152x864, 832x1216, 1216x832,
1024x576 and 576x1024. The existing browser canvas center-crop/resize normalizes
the reference to the selected output dimensions. Backend dimension validation
remains in place. Forge behavior is unchanged. Available VRAM can still limit
larger sizes. Do not equate a selectable size with a tested GPU configuration.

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
sd-server batch support. Each request retains the existing 600-second backend and
630-second web timeout. No request spans an entire four-image batch. The page must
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

## Verification

```bash
php tests/image/diagnostics_archive.php
php tests/image/render.php > /tmp/mara-image-ui.html
# With jsdom installed in your test environment:
node tests/image/ui.cjs /tmp/mara-image-ui.html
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
