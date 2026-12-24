# Base-model selection by engine

Each saved character stores its chat engine in `models.provider`. The model
editor requests the base-model catalogue through `/model_ajax/providermodels`
with that engine: llama.cpp lists local GGUFs, Ollama lists installed models,
and the OpenAI-compatible engine requests its configured API's `/models`.

The editor clears the previous engine's options immediately on switching.
Selections are remembered separately for each engine while the editor is open.
An unavailable local catalogue restores both the previous engine and selection;
an unavailable external catalogue allows only its own remembered/manual model ID.
The sidebar character selector follows the saved `system.provider` setting.
The repository applies this filter together with the existing ownership/admin
rules. Change and save the engine in Settings to switch sidebar catalogues.
If the previously active character belongs to another engine, a disabled
placeholder asks for an explicit new selection. An empty catalogue never falls
back to characters from other engines. The character management page still
shows all accessible characters for editing.

Venice and Featherless currently share the `openai` engine and one global
endpoint configuration. This change does not add endpoint-specific character
bindings. Available optional API metadata and its endpoint identity are now
shown separately; see `EXTERNAL_MODEL_METADATA.md`. Missing capabilities are
never inferred from model names.

Regression check (Node.js with jsdom available):

```sh
node tests/model_provider_selection.cjs
php tests/sidebar_provider_selection.php
```

The test exercises the actual editor script, pending responses, successful
engine changes, manual API IDs, repeated switches and catalogue failures.
