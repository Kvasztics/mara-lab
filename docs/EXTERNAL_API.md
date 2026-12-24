# External OpenAI-compatible chat provider

Mara can use a remote **Chat Completions** service alongside Ollama and
llama.cpp. Venice and Featherless are supported service examples. This does not implement the
OpenAI Responses API or change the Image or embedding providers.

## Configure Featherless

1. Sign in as an administrator. Open Settings → System.
2. Select **External API (OpenAI compatible)** in the model server selector.
3. Set the base URL to `https://api.featherless.ai/v1` (no trailing
   `/chat/completions`), enter your API token, and save.
4. Return to Settings and test the connection. The test reads the **saved**
   `/models` catalogue; it does not generate text. It deliberately ignores
   a draft URL so the stored credential is never sent to an unconfirmed
   destination by a connection test. A successful catalogue read is not proof
   of generation access or native tool support; verify those with a real reply.
5. Create or edit a Mara character, choose the external provider, then choose
   a model from the list. The list shows at most 1,000 sorted IDs. For other
   models, paste the exact ID advertised by the provider into **Exact external
   model ID**. Clicking Use model ID or saving the form applies it.
6. Set the context budget from that model's provider documentation. Start
   with a short message. Then enable Tools only for a model that supports
   native tool calling and test a simple read-only tool.

Featherless hosts a catalogue of Hugging Face model IDs; this does **not**
mean that every Hugging Face repository is available. Model access and tool
support depend on the service/model/account. An ID is not a local GGUF
filename. No download of model weights is needed on the Pi.

The URL and token are shared by all characters using this provider. Configure
one external service at a time. Switching to another service changes the
endpoint for all external characters, so their model IDs must match it.

Empty token input preserves the stored token; the deletion switch explicitly
removes it. Entering a new nonempty token replaces it. Saved tokens are not
rendered back into HTML/JavaScript or included in character cards. Credentials
are stored in the application's existing database settings, not encrypted at
rest; protect database backups and access accordingly. Settings changes and
remote connection tests require an administrator and a session CSRF token.

## Compatibility and operational behavior

- Bearer authentication, `/models`, and `/chat/completions` are supported.
  The base URL must use HTTPS. HTTP is accepted only for loopback development.
  TLS verification stays enabled, and redirects are not followed with secrets.
- Both regular JSON responses and streamed SSE replies work. Streaming
  requests use `stream_options.include_usage`. The service must support this
  OpenAI-compatible option; there is no silent retry or vendor fallback.
- Native function tool calls use Mara's existing tool loop, including MCP
  tools. IDs and JSON argument strings are retained across tool turns.
  No synthetic tool call is inferred from free-form model text.
- Streamed tool arguments are assembled across chunks. Incomplete streams
  fail rather than treating partial content as a completed answer.
- Usage counts come from the API when supplied. No local price estimate is
  invented. Account limits/billing remain with the external provider.
- Only `temperature`, `top_p`, `presence_penalty`, `frequency_penalty`,
  positive `max_tokens`, and `seed` sampling options are forwarded. The Auto
  token setting omits `max_tokens`, leaving the provider default in effect.
  Local runtime/GPU and llama.cpp sampling settings are not sent.
- Provider-specific thinking controls are not mapped. The Thinking switch
  therefore does not change remote reasoning mode. Returned
  `reasoning_content`/`reasoning` can be displayed by Mara's existing UI.
- `/models` does not standardize optional capabilities. Mara reads documented
  Venice and Featherless metadata and displays available fields; absent fields
  remain unknown. See [model metadata](EXTERNAL_MODEL_METADATA.md). Image message
  conversion is supported, but actual multimodal input depends on the remote
  model/API. External image generation has its own independent configuration;
  this chat adapter does not provide remote embeddings.
- On the official Venice endpoint, the Web Search capability switch permits
  provider-native search in automatic mode, independently of function tools.
  Other endpoints receive no Venice-specific search parameters. See
  [native search](PORTRAITS_NATIVE_SEARCH.md).
- Remote model activation makes no warm-up generation request and does not
  stop local inference services. Local GPU availability is unnecessary for
  remote chat. Other locally configured integrations still have their own
  availability requirements.
- Generation timeout defaults to 180 seconds (configurable 15–600). Catalogue
  requests are capped at 30 seconds. Web-server/proxy timeouts must also permit
  long requests. HTTP 401/403, 402, 404, 429 and timeout failures get distinct
  local messages. Error bodies are retained in Model Communication diagnostics
  after credential filtering, with a bounded size and explicit truncation fields.
  Authorization headers are never logged. See [HTTP diagnostics](EXTERNAL_MODEL_METADATA.md).
  Successful chat responses use the existing communication log.

Existing installations do not need a SQL migration or an edit to ignored
`config/config.php`: missing settings are inserted on save, and the provider
registry extends the legacy provider list. Fresh installations include the
provider in their generated configuration. Choose External API only to skip
local backend setup entirely. External credentials are configured in the UI
afterwards. API tokens never need to be committed to Git.

## Validation

No live Featherless credential is needed for the isolated tests:

```sh
php tests/openai_provider.php
php tests/openai_settings.php
php tests/openai_activation.php
php tests/openai_routes.php
# Optional browser-DOM tests, with jsdom available in NODE_PATH:
node tests/openai_ui.cjs
python3 tests/installer_fresh.py
```

The PHP tests replace HTTP/SQL with fixtures, exercising request encoding,
streamed UTF-8/tool calls/usage, error handling and log redaction, settings
insert/keep/replace/delete, old-config discovery, local-provider isolation,
server-side access checks and credential-safe connection testing. They do not
claim live service interoperability; verify a real reply and tool call using
your account after deployment.

Official service documentation:
- <https://featherless.ai/docs>
- <https://featherless.ai/docs/quickstart-guide>

Validation note for the baseline `5773370`: the pre-existing
`tests/chat_gates.php` fixture calls the current Chat class with a fake
`mChat` that lacks `getChat()`. It fails identically before and after this
patch. The newer `tool_feedback.php`, `tool_responses.php`,
`mcp_registry.php`, `capability_cache.php` and `ollama_empty_tool_history.php`
checks passed during this change. Live Featherless generation remains an
account-side deployment check.

## Follow-up tasks (recorded 2026-12-22)

- [ ] Normalize the optional metadata returned by Venice, Featherless and
  other chat providers into common fields (context, tools, vision, reasoning,
  quantization, etc.). Read only fields that are actually present; preserve
  unknown versus explicitly false values. Do not infer capabilities from names.
- [ ] Scope saved/selectable chat models to the active provider and external
  endpoint identity. Switching between local engines or external services must
  clear incompatible selections, so a saved llama.cpp base model cannot remain
  selected for an external API. Account for the fact that current `openai`
  characters share one globally configured endpoint, rather than pretending
  that the backend name alone identifies Venice versus Featherless.

The external Image backend already uses separate typed Venice generate/edit
catalogues and clears previous model selections when its configuration is
saved. The broader chat-metadata and chat-selector work above remains pending.
