# External image API (MaraImg)

MaraImg supports a third backend, **External image API**, alongside Forge and
Qwen Image 2.1. It uses the existing per-user gallery, downloads and batch
selection. No local GPU, model download, GD or new PHP package is needed.

## Configure

Open MaraImg → Settings as an administrator. The new external-API card has:

- **Profile:** OpenAI-compatible or Venice.
- **Base URL:** e.g. `https://api.venice.ai/api/v1` for Venice, or
  `https://api.openai.com/v1` for OpenAI. Do not append the image endpoint.
- **API token:** separate from chat. Blank input preserves the saved value;
  the deletion checkbox explicitly clears it. Saved tokens are not returned
  to the browser or written into image diagnostics.
- **Chat image-generation model (optional):** an explicit generation model ID
  for the existing `generate_image` chat tool. Blank disables external image
  generation through that tool; no paid model is automatically chosen.
- **Timeout:** 30–1800 seconds, default 300.

**Save and use** saves the configuration and makes External image API the
application's default image backend. The connection test reads the catalogue
at the **saved** endpoint, ignoring any draft URL/token. It does not generate
an image or prove access to a particular image model.

Then use the Generate tab. Select a model, or enter its exact ID. For Venice,
generation and editing have separate catalogues and IDs; changing the editing
switch changes the model list. To edit, upload/select an image, enable the
existing image-to-image switch and describe the modification.

Venice uses `GET /models?type=image` and `?type=inpaint`. Known aspect ratios,
resolutions, quality options and prompt limits are used when present. Missing
fields remain unknown; they are not inferred from an ID. A generic OpenAI
`/models` catalogue has no standardized image-capability flag, so untyped
entries are not all presented as image models. Manual IDs work even when a
generic service has no `/models` endpoint (404/405/501).

## Request formats

| Profile | Generate | Edit | Image response |
| --- | --- | --- | --- |
| OpenAI-compatible | JSON `/images/generations` | multipart `/images/edits`, one input file | `data[0].b64_json` or a public HTTPS `data[0].url` |
| Venice | JSON `/image/generate` | JSON `/image/edit`, base64 input | `images[0]` base64, or a binary PNG/JPEG/WebP |

The initial version handles **one reference image and text instructions**, not
provider masks, multi-reference editing, remote upscaling or streamed partial
image previews. Crop and gallery selection remain available. Qwen-specific
visual annotation, RGBA framing and VAE controls are hidden for the external
backend; local settings and engine behavior stay independent.

The generic payload includes model/prompt, one image per request, and only
explicitly selected size, quality or output format. Default omits an optional
parameter instead of guessing. Supported options vary by model/service.

Venice's native profile supports model-default sizing, explicit aspect ratio
or pixel dimensions for pixel models, optional resolution/format, and its
safe-mode setting. Pixel fields are never mixed with explicit aspect ratio;
models advertising aspect ratios reject pixel mode locally. Quality is sent
only when advertised in the generation catalogue; `/image/edit` does not
accept it. Optional advanced generation controls send steps, CFG, seed and
negative prompt. Explicit unsupported capability flags suppress those fields;
unknown support is not assumed to be guaranteed. Their effects and limits
remain provider-dependent. Unsupported parameters are reported as errors,
never retried silently.

Image counts 1/2/4 are explicit **sequential** generation requests, one image
per request. Each may be billed separately. A later failure preserves earlier
successful images and stops the batch. No local progress polling, fake
percentage, cancellation claim, automatic paid retry or Pollinations fallback
is used for the remote backend. A timeout does not guarantee that the provider
stopped work; manually submitting another request can incur another charge.

## Storage and transport

- Input is validated with the existing image input validator (PNG/JPEG/WebP,
  at most 10 MiB and bounded dimensions).
- Output is checked before saving; supported formats are PNG/JPEG/WebP,
  at most 16 MiB and 32 million pixels. JSON transport is bounded to 24 MiB.
  Large images may need a compressed output format or smaller resolution.
- Storage is checked before generation. Generic multipart uploads use private
  temporary files, deleted on success and failure.
- TLS verification remains enabled; credential-bearing API requests do not
  follow redirects. Admin-configured endpoints require HTTPS, except loopback
  development URLs.
- API-returned download URLs use a separate credential-free fetch, HTTPS/443,
  validated public IPv4 DNS answers pinned to curl, no proxy and no redirects.
  IPv6-only download hosts and redirecting CDNs are not supported in this
  initial version. Unsafe/unavailable downloads produce an error, not another
  generation request.
- Settings save/test requires admin access, POST and the Image session CSRF
  token. Generation requires a logged-in user and valid Image CSRF token.
- Credentials use the existing server-side settings table, not encryption at
  rest. Protect database access and backups. No SQL migration is required.

## Validation

Isolated PHP tests:

```sh
php tests/image/external_api.php
php tests/image/external_settings.php
php tests/image/external_routes.php
php tests/image/external_tool.php
php tests/image/render.php > /tmp/mara-image-ui.html
# jsdom is required only for optional DOM tests:
node tests/image/external_ui.cjs /tmp/mara-image-ui.html
```

These replace network/SQL with fixtures; no live image request is submitted or
charged. Verify an actual model with the user's account after deployment.
Existing Image UI, crop, visual annotation, multi-reference, runtime, gallery
and storage tests should continue to pass. Provider features, limits and model
IDs remain subject to the live service catalogue.

Official references:
- <https://docs.venice.ai/api-reference/endpoint/image/generate>
- <https://docs.venice.ai/api-reference/endpoint/image/edit>
- <https://docs.venice.ai/api-reference/endpoint/models/list>
- <https://developers.openai.com/api/reference/resources/images/methods/generate>
- <https://developers.openai.com/api/reference/resources/images/methods/edit>
