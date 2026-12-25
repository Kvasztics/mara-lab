# Mara Lab

**An AI workspace for character chat, local or external models, tools, images and persistent memory.**

![Mara Lab — character chat with Emotional Ball and user interaction ratings](docs/screenshots/maralab-chat-demo.png)

Mara Lab is an experimental environment for exploring how AI models respond when given distinct roles, traits, and a configurable **Psyché**—a character profile with personality, persistent memories, and a recorded reason for each revision. It was created to observe their behavior, reactions, and capabilities in depth, and to explore how these change with different configurations and interactions.

Roleplay is both a creative use case and a way to explore model behavior. Build characters, place them in different scenarios, and observe how their responses, role consistency, and persistent memories evolve across conversations.

Mara Lab is under active development. It supports exploratory observation and experimentation; it is not a validated scientific benchmark.

## What you can explore

- **Roles and personalities:** configure system prompts and Psyché profiles, with a history of character revisions.
- **Memory across conversations:** an enabled `update_memory` tool lets the model initiate updates to its current Psyché memory, preserving information it considers useful for future conversations. Memory can be reviewed in the character settings.
- **The model's view of the user:** the `rate_user` tool records model-generated assessments of engagement, trust, affinity, curiosity, frustration, and respect. These are outputs to study, not objective measurements of the person.
- **Image prompts as an observation record:** retain image-generation prompts for later examination of how the model translates conversation into visual instructions.
- **Generation settings and measurements:** adjust sampling and context settings, and inspect token counts, generation time, and speed.

The model can update its memory through an enabled tool. Its full personality profile remains editable through the interface; autonomous rewriting of the entire Psyché is not part of the current toolset.

## Features

Mara Lab is built with PHP and JavaScript. No application framework is required.

### Model providers

Mara Lab supports **Ollama**, **llama.cpp**, and **external OpenAI-compatible Chat Completions APIs**, including Venice and Featherless. A Raspberry Pi can serve the interface and tools while inference runs through an external API; a local GPU is not required for this setup.

Configure the external chat base URL/token in Settings, then select an exact provider model ID in the character editor. Chat and image API credentials are separate. The model selectors filter by the active engine. Only one external chat endpoint/account is configured at a time; switching services requires matching model IDs.

The editor displays available provider metadata: context and output limits, descriptions, capabilities, prices and other optional fields. Missing values remain unknown. Connection testing reads the model catalogue; a successful test does not guarantee generation access or tool support. See [external chat setup](docs/EXTERNAL_API.md), [model information and diagnostics](docs/EXTERNAL_MODEL_METADATA.md), and [model selectors](docs/MODEL_SELECTOR.md).

A Mara model configuration combines a base model with its prompts, character profile, generation settings, and enabled tools. Multiple characters can therefore explore different behavior using the same base model.

### Long-term memory with Memgine

Mara Lab integrates with [Memgine](https://github.com/Kvasztics/Memgine) through its memory API. Memgine extracts memory suggestions, stores approved memories in SQLite, and retrieves relevant context for later conversations. Suggestions can be reviewed and edited from Mara.

Profile and context memories are scoped to the client, user, and model. Project memories additionally belong to a specific conversation. Configure the Memgine API URL and API key in Mara's Memory settings. Memgine runs as a separate service and provides its own extraction model connection, optional SPLADE retrieval, and Dreaming workflow.

### Character cards and roleplay

Import Tavern **V1, V2 and V3 character cards** as JSON or PNG from the model management page. Imports open in the character editor for review before saving as a new character. Select a provider and base model; imported cards do not automatically enable tools.

- **Portable export:** download characters as JSON or portrait PNG. New Mara characters export as V2; imported V3 cards retain their format. V1 imports are converted to V2, with extra legacy fields preserved.
- **Mara settings:** a namespaced extension carries supported generation parameters and the Psyché profile. Psyché memory is excluded by default and can be included explicitly when exporting. Cards without supported parameter extensions use Mara defaults.
- **Roleplay names:** `{{user}}` resolves to the signed-in user's name; `{{char}}` and `{{assistant}}` resolve to the character's name when building runtime context. Stored card text is preserved.
- **Opening messages:** starting a new conversation with a card's `first_mes` saves and displays it as a real assistant message, without model generation. Subsequent replies continue that conversation.
- **Dialogue examples:** `mes_example` is kept separate from the editable Psyché and supplied as illustrative style guidance, not as actual conversation history.

Original card fields and unknown extensions are retained. Lorebooks, alternate greetings and post-history instructions are preserved for export but are not yet used by chat. CHARX archives and additional card assets are not currently supported. This is character-card interoperability, not complete support for every Tavern frontend feature.

### Library and user accounts

Library works **without Memgine**: upload files, preview supported types, download/delete them, add manual descriptions and tags, and filter by tag. Local `search_file` searches filename, tag and description keywords; it does not read document contents or provide semantic retrieval. Files are private per account and stored outside the web root. With Memgine configured, Library uses that separate service; switching modes does not migrate files. See [local Library](docs/LOCAL_LIBRARY.md).

An interactive [account creation helper](docs/ACTIVE_USER_ACCOUNTS.md) creates ordinary users with hashed passwords. Public and personal characters, conversations and Library ownership remain distinct. Each chat request includes the signed-in user's chosen display name and ID in the first system message; saved character prompts are preserved. The chosen name is used as the form of address rather than guessing a first name from a full name.

### Built-in and custom tools

| Tool | Purpose |
| --- | --- |
| `search_web` | Search through a configured compatible web-search service, such as SearXNG. |
| `search_images` | Find existing images through SearXNG, returning image URLs, thumbnails and source page links. |
| `visit_webpage` | Retrieve web-page content for the model. |
| `search_file` | Find private Library files by filename, tags or description; content/semantic capabilities depend on the Library backend. |
| `show_results` | Display selected saved file, image or web results and continue previous result lists. |
| `trefle_lookup` | Read botanical and growth data from Trefle with a configured API token. |
| `openplantdb_lookup` | Query a separately installed local OpenPlantDB snapshot. |
| `plantsolve_lookup` | Read public PlantSolve care guides and related documentation with attribution. |
| `openfarmplanner_query` | Read a configured private OpenFarmPlanner project; no project writes. |
| `agrifood_query` | Discover and query supported European Commission agricultural market datasets. |
| `mcp_connect` | Discover and call explicitly allowed tools on a configured Streamable HTTP MCP server, including STACON. |
| `create_cad` | Create structured 2D geometry as DXF, SVG preview and JSON. |
| `cad_program` | Create or revise owned 2D CAD artifacts with a restricted drawing language. |
| `generate_image` | Generate images through a configured image backend, retaining the prompts for later inspection. |
| `rate_user` | Record the model's assessment of the user's interaction. |
| `update_memory` | Update persistent memory for the current Psyché. |
| `update_emotional_state` | Record eight fictional character emotion values and a short explanatory note for the Emotional Ball feature. |

Tools can be enabled per model. Custom tools can be added by implementing the [tool interface](core/tools/ToolInterface.php) and following the existing registration and execution conventions in [core/tools](core/tools). Tool use depends on the selected model's capabilities and configuration. Web search and image generation require separately configured services.

The model's **Web Search capability switch** separately permits native Venice search in automatic mode, where supported. It is independent of function tools and does not provide generic built-in search for every OpenAI-compatible service. The `search_web` tool still needs its own search endpoint. See [native search and portraits](docs/PORTRAITS_NATIVE_SEARCH.md).

Tool results can be inspected in each reply's raw tool-response panel. Model Communication logs include credential-filtered provider error bodies and truncation markers, making API rejections diagnosable.

Tool setup guides: [Trefle](docs/TREFLE_TOOL.md), [OpenPlantDB](docs/OPENPLANTDB_TOOL.md), [PlantSolve](docs/PLANTSOLVE_TOOL.md), [OpenFarmPlanner](docs/OPENFARMPLANNER_TOOL.md), [Agrifood](docs/AGRIFOOD_TOOL.md), [MCP client](docs/MCP_CLIENT.md).

### MaraImg

MaraImg is the dedicated image workspace, with **Forge**, **Qwen Image 2.1 via stable-diffusion.cpp**, and **external image APIs**. A personal gallery retains generated images, metadata and reusable prompts.

- **Forge:** batch generation, image-to-image processing, upscaling, progress and interruption.
- **Qwen Image 2.1:** text generation, ordered multiple reference images, sequential 1/2/4-image requests, shared editing/generation sizes and aspect-ratio labels, native high-resolution presets, VAE tiling and an optional transparency prompt mode. Actual size, alpha output and performance depend on the model/server and hardware.
- **Browser editors:** crop images with free or fixed aspect ratios; add editable visual annotations to Qwen references. These marks are visual instructions, not a Forge inpainting mask.
- **Gallery:** individual or select-all toggles, selected-image deletion and ZIP download.
- **Diagnostics and runtime:** per-user application events in the Image Settings tab, separate backend timeouts, and optional managed local service launch settings.
- **External APIs:** OpenAI-compatible and Venice profiles with a separate URL/token, model catalogue and exact model ID, generation and supported single-image editing. Settings shares the same image profile with MaraImg; chat's `generate_image` tool uses its explicitly selected image model. Local GPU software is unnecessary for external requests.

Upload a local reference or choose one from the gallery. Portraits can also be uploaded directly from the scrollable character-image picker.

Local image backends and weights require separate installation. External API usage is billed by the chosen provider. Available operations and parameters depend on the selected backend/model. See [image workspace details](docs/IMAGE_IMPROVEMENTS.md) and [external image APIs](docs/EXTERNAL_IMAGE_API.md).

### RAG knowledge management

Create and edit knowledge sources, assign them to models, and configure retrieval similarity and result limits. Shared and personal knowledge sources allow characters to work with relevant reference material. Retrieval requires a configured embedding provider and model.

### Voice interaction

- **Text to speech:** browser speech synthesis, optional Edge online, XTTS, Piper, and eSpeak NG.
- **Edge online:** server-side MP3 speech using an isolated optional `edge-tts` environment, with catalogue/voice preview and saved profiles. It can play through Chrome/Firefox without their native voice lists. Internet and upstream availability are required; see [Edge online setup](docs/EDGE_ONLINE_SPEECH.md).
- **Browser engine:** test voices in Settings → Voice management, save a browser voice profile under Voices and assign it to a character. Playback uses the viewing device; no speech server is required on the Pi. Voice availability and local/network processing depend on that device. See [browser speech](docs/BROWSER_SPEECH.md).
- **Speech to text:** browser speech recognition and a Whisper integration.

Voice features require the corresponding dependencies, services, and models where applicable. Browser microphone access also depends on browser support, permissions, and a suitable secure connection.

### Conversation editing

- **Regenerate the latest response:** request a new answer without duplicating
  your user message. The previous response remains saved if generation fails.
- **Delete a message pair:** remove a response and its corresponding user
  message after confirmation. Later messages remain in the conversation.

Imported opening greetings have no corresponding user message and are excluded
from these actions.

### Repetition control with DRY

For llama.cpp characters, configure DRY strength, penalty growth, allowed
repetition length and the token window, including a full-context option.
DRY penalizes repeated token sequences and is disabled by default.

DRY settings are preserved in the Mara Lab character-card extension.
They are not applied to Ollama requests.

### Image understanding

Upload an image in chat and discuss it with a vision-capable model.
Ollama, llama.cpp and the external Chat Completions adapter support image message inputs; the selected model/API must accept them.
For llama.cpp, configure the matching multimodal projector when required
by the selected model.

Image understanding depends on the selected model's capabilities.

### Interface

English and Hungarian UI translations, character portraits, conversation management, and personal or public model configurations.

## Getting started

The current installer targets **Debian 13**, with **ARM64 or x86_64** and systemd. It installs the web application with nginx, PHP 8.4, and MariaDB, creates the database and initial administrator, and asks which model providers to configure, including an external-API-only choice.

```bash
git clone https://github.com/Kvasztics/mara-lab.git
cd mara-lab
sudo bash install/install.sh --dry-run
sudo bash install/install.sh
```

By default, the application is installed in `/var/www/mara-lab`, uses database `maralab`, and is served on port **8081**. After installation, open:

```text
http://YOUR_SERVER:8081/auth/login
```

Use the administrator credentials entered during installation. In Settings, review the provider configuration and select your UI language. Then create your first Mara model and character.

**External-API-only installations require no local inference server or model weights.** Enter the chat URL/token in Settings after login; configure image APIs separately if needed.

**Installing a backend does not download an AI model.** Existing Ollama servers must be running during setup. Existing llama.cpp installations require a local executable and a readable GGUF model directory. New llama.cpp installation currently builds a CPU backend.

See the [installation guide](install/README.md) for provider choices, alternate ports and paths, and troubleshooting. Installer prompts and messages are in English.

## Current status and next steps

A fresh Mara application and database have been tested on a Raspberry Pi 4, with local llama.cpp and external API chat/image workflows tested in the installed application. Installer source-copy/provider-selection checks run in isolation. The new external-API-only bootstrap and installation of new Ollama/llama.cpp backends still need a full clean-machine end-to-end test.

Planned work includes:

- **Video understanding:** exploring supported models for viewing and interpreting video content.
- Additional providers and tools.
- Broader installation testing.

Available capabilities depend on the chosen base model, hardware, and external services. The installer supports new installations; it does not upgrade an existing Mara installation. It copies its current source tree, so ordinary feature changes need an up-to-date source checkout rather than a newly generated installer. Dependency, schema, permission and bootstrap changes do require installer updates.

## Development

Mara Lab uses PHP, JavaScript, and MariaDB. Application code lives in `core/`, database access in `database/`, templates in `tpl/`, and public assets in `public/`.

Runtime settings are stored in the database. The supported provider allowlist and database credentials are configured in `config/config.php`; [config/config_example.php](config/config_example.php) provides a template for manual configuration. The installer generates the real configuration automatically.

Ideas for experiments, new tools, and reproducible bug reports are welcome through [GitHub Issues](https://github.com/Kvasztics/mara-lab/issues). When reporting unexpected behavior, include the provider, base model, relevant settings, and reproduction steps.

## License

Mara Lab's original code is licensed under the
[GNU Affero General Public License v3.0 only](LICENSE)
(SPDX: `AGPL-3.0-only`).

Personal and commercial use, modification and redistribution are permitted
under the license. Redistributed versions must retain the required notices
and provide the corresponding source under the AGPL. Modified versions
offered over a network must also offer their corresponding source to users
interacting with them remotely.

Third-party components, models and assets remain subject to their own
licenses. See [NOTICE](NOTICE) for attribution.

