# Basic Library without Memgine

When no Memgine key is configured, `Memgine::library()` routes Library operations
to the local store. When a key is configured it keeps using Memgine; a remote
failure never silently switches storage. The UI explains the active local mode.
Enabling Memgine later shows its separate library. There is no automatic copy,
merge or deletion of local files; disable the key to access the local store again.

The local mode supports uploads, downloads and existing safe previews, deletion,
duplicate detection per user, manual descriptions, tags and tag filtering.
`search_file` searches filename/tag/description keywords case-insensitively,
requiring every query word. It returns metadata and explicitly reports that file
contents were not searched. It does not extract documents, run vision, generate
descriptions, create embeddings or claim semantic search. Analysis controls are
not offered for local files.

Files and metadata stay outside the web root under `var/library/user_<id>/`.
Blob filenames are random IDs, not user-provided filenames. Files are mode 0600
and user directories 0700, owned by the web worker. All operations lock the user
store and metadata updates use atomic replacement. Description/tag saves check
versions to reject stale edits. Index corruption fails closed rather than
resetting the store. A user cannot read, list or delete another user's files.
The existing authenticated media controller continues to enforce user ownership.

Limits: 32 MiB/file, 256 MiB/user, 1,000 files/user and an 8 MiB metadata index.
PHP/nginx may impose a smaller upload limit, which the UI already displays.
Descriptions are at most 16,000 UTF-8 characters; at most 20 tags of 64 characters
each are accepted. Duplicate bytes consume no extra storage. Accepted types match
the existing upload picker; HTML/code text is served as plain text and images are
validated before preview. Unrecognized video/document formats are download-only.

The installer creates the private storage directory; the update helper does too.
The directory is Git-ignored and excluded from installer source copying.
Back up this directory separately from source code. There is no database schema
change or additional package requirement.

## Shared image API settings

Settings -> Image generation -> External image API now exposes the same profile,
URL, token, timeout and exact chat model ID as MaraImg. It does not create a second
image configuration. Chat and image API settings remain separate. Blank token
preserves the saved token; explicit deletion clears it. Credentials are never
rendered in the page. Saving requires an authenticated administrator and CSRF.
The chat image tool uses the explicit model ID and provider defaults; leaving it
blank prevents API image generation from chat. Local-backend selection hides and
disables the API fields, preserving their saved configuration.

## Web Search capability switch

The model editor's `capabilities.web_search` switch now permits native Venice
web search in automatic mode, independently of function tools. This is available
only for the official Venice Chat Completions endpoint. The separate `search_web`
tool still depends on Tools, its selection and a configured search endpoint.
See `PORTRAITS_NATIVE_SEARCH.md` for the native mode and citations.

## Validation

```sh
php tests/local_library.php
php tests/settings_image_api.php
php tests/settings_image_api.php csrf
php tests/settings_image_api.php admin
php tests/settings_image_api.php invalid
php tests/library_tags.php
php tests/search_results.php
php tests/settings_image_render.php en > /tmp/settings-image-en.html
node tests/settings_image_ui.cjs /tmp/settings-image-en.html
```

The UI test requires jsdom on the development machine, not on the deployed Pi.
Both English and Hungarian pages were rendered and tested. No paid image request
or remote Memgine service is used by these tests.
