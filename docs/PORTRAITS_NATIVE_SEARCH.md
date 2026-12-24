# Portrait gallery and native Venice web search

## Portrait selection

The model editor's existing image chooser now has a bounded viewport-height
column layout. Its gallery body scrolls independently while header/footer remain
available. An Upload button beside the localized heading accepts a local PNG,
JPEG or WebP. The new image is inserted into the existing gallery and immediately
selected; saving the character remains an explicit separate action.

`POST /model_ajax/uploadportrait` requires login, the existing character-card
CSRF token and permission to edit the target character (or a new-character ID).
Uploads use PHP's uploaded-file check and the existing image-input validator:
10 MiB/file, up to 8192 per dimension and 32 megapixels. PHP/nginx may impose a
smaller upload limit. MIME comes from decoded image headers; the original user
filename never controls storage paths. SVG and non-raster payloads are rejected.
Files use random names in the existing **shared public portrait gallery** under
`public/assets/img/models/`, not the private Library. They are static image files,
mode 0644. The gallery directory must be writable by the web worker, which the
update helper and existing installer arrange. A lock serializes writes/quota
checks: at most 1,000 uploaded portraits / 256 MiB per user. Writes are atomic.
Generated portrait filenames and temporary/lock files are Git-ignored and omitted
when installer sources are copied. Source-code backups do not include uploads.

## Native search switch

For `https://api.venice.ai/api/v1`, the existing model Web Search switch now maps
to `venice_parameters.enable_web_search`: enabled -> `auto`, disabled -> `off`.
Automatic mode lets the provider decide when to search; it does not force search
on every greeting. The flag is read from the model's saved capabilities and does
not depend on Tools or any allowed function-tool selection. Known current-model
metadata explicitly rejecting native web search forces it off.

The editor offers this native switch only for the official Venice endpoint and
when the model is not explicitly unsupported. Other API services and local
engines receive no Venice-specific fields. This is a provider integration, not
a universal OpenAI Chat Completions parameter. A custom proxy would need explicit
support rather than hostname guessing. The separate `search_web` tool and its
endpoint remain unchanged; `search_images` and `visit_webpage` are separate too.
Provider-native searches may have provider-specific billing and limits.

Citations are requested, including the first SSE metadata frame. Synthetic
search-document tool calls are explicitly disabled. Returned HTTP(S) source URLs
are validated and their labels are escaped; source numbers retain provider order.
Source links are appended to final text and streamed text identically and thus
persist in chat history. No URL is invented and no source is fetched by Mara.
No returned citations means no source appendix; enabling auto does not prove a
search actually occurred. Metadata keeps mode and validated sources separately.
Intermediate function-tool responses are not given a final-answer source appendix.
Existing error logging, redaction and no-automatic-retry behavior remain.

## Tests

```sh
php tests/native_web_search.php
php tests/model_portrait.php
php tests/model_portrait_render.php en > /tmp/portrait-en.html
node tests/model_portrait_ui.cjs /tmp/portrait-en.html
node tests/external_model_ui.cjs
```

Fake-HTTP tests exercise independent on/off, explicit capability rejection,
provider isolation, source validation and stream/history parity. Upload tests use
the real controller/service with a controlled uploaded-file fixture, including
CSRF/ownership, invalid payloads, random filenames and exact saved bytes. The real
portrait template is rendered in HU/EN and tested with the actual client script
and modal CSS in jsdom. Node.js is a development-only test dependency.

Venice documentation checked 2026-12-24:
[Chat Completions](https://docs.venice.ai/api-reference/endpoint/chat/completions)
