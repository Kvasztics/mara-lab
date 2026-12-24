# External chat model metadata and HTTP diagnostics

## Catalogue information

The OpenAI-compatible provider now preserves the records returned by `/models`
and normalizes documented optional fields for display. It still returns the
same model-ID selector list to callers. Explicitly non-text catalogue records
are excluded from the chat-model selector. Unknown/manual IDs remain usable.

Venice's `model_spec` supplies the model description, available context,
individual capabilities, quantization, privacy, offline flag and prices when
those fields exist. The supported capability flags are mapped individually:
function calling, image/video/audio input, reasoning, structured output and
provider-native web search. The later native-search integration connects the
model's Web Search switch to Venice automatic mode without changing Mara's
separate `search_web` tool configuration; see `PORTRAITS_NATIVE_SEARCH.md`.

Featherless has a capped/pinned default catalogue. For model details the adapter
requests `/models/{encoded-model-id}` on the exact `api.featherless.ai` host;
this also works for a manually entered ID absent from the default list. It reads
context, maximum output, explicit feature flags, parameter counts, model class,
license, deployment/availability, gating and plan availability when reported.
It does not guess capabilities from model names, model classes or parameter sizes.

The UI shows a localized provider-information section in the model editor.
Explicitly false Tools/Thinking support disables that capability's checkbox;
a missing capability remains unknown and configurable even if another field is
known. Descriptions are rendered as text, never HTML. A selected model's data
is fetched when editing/selecting it, with no paid generation/warm-up call.
Save the character to retain metadata in the existing `modelinfo` column. The
management cards then show context/output information and explicit tool rejection.
Missing values are omitted, not converted to zero, false or invented facts.

Prices are labeled USD per million tokens. Venice's token prices already use
that unit. Featherless numeric `input`/`output` prices also use that unit; if only
documented per-token `prompt`/`completion` strings exist they are multiplied by
one million. Zero is a valid price. No new billing or sampling settings are sent.
Catalogue and details requests use saved URL/token; credentials are not exposed.
Endpoint and retrieval time are stored to make the source clear. Availability
and prices are snapshots, not guarantees. Different external endpoints still
share the global OpenAI-compatible chat configuration; this does not add
per-character service/account bindings.

Generic OpenAI-compatible servers that report only IDs still work. Fields stay
unknown. No extra capability request is made automatically on every chat turn.
If the catalogue/detail request fails, the model editor clears old model facts
rather than displaying them as facts about a newly selected model.

## HTTP error response bodies

The adapter records the response body before throwing on a non-success HTTP
status, so `raw_response` now contains a provider's JSON or HTML error instead
of always being null. This works for non-streaming requests and HTTP rejections
of streaming requests. In-band SSE errors also retain a redacted diagnostic
prefix if the stream parser throws. Successful non-streaming replies retain their original
wire body too. Existing HTTP status, local request ID and duration remain.

Stored API keys (including URL/JSON-escaped forms), bearer credentials, common
JSON secret fields and secret URL query values are redacted. Response headers
and outgoing Authorization headers are not logged. The diagnostic body is
limited to 1 MiB after redaction, with `raw_response_truncated` and
`raw_response_bytes_received` indicating the retained limit/received buffer.
Connection failures without a body may remain empty; oversized transport data
is still rejected by the existing 16 MiB response limit. There is no automatic
retry or fallback generation. Large error entries are readable in the existing
communication-log viewer (bounded 4 MiB tail; other log limits unchanged).

## Validation

```sh
php tests/external_model_metadata.php
php tests/communication_error_view.php
node tests/external_model_ui.cjs
node tests/model_provider_selection.cjs
node tests/openai_ui.cjs
```

The PHP tests use fake HTTP fixtures with the actual adapter, including catalogue
schemas, explicit false/partial unknown, exact Featherless lookup, price units,
HTTP JSON/HTML errors, token redaction and truncation. The UI tests use jsdom on
the development machine; Node.js is not needed on the deployed Pi.

Sources checked 2026-12-24:
- [Venice model catalogue](https://docs.venice.ai/api-reference/endpoint/models/list)
- [Featherless models and details](https://featherless.ai/docs/api-reference-models)
