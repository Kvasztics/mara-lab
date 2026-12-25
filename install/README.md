# Installing Mara Lab

The installer is an early test version for **Debian 13**, **ARM64 or x86_64**, and **systemd**. It creates a new Mara Lab installation from the source directory containing the script.

## Quick start

From the repository root:

```bash
sudo bash install/install.sh --dry-run
sudo bash install/install.sh
```

`--dry-run` checks the platform, target conflicts, and base package status without changing the system. It does not test provider connectivity.

During installation, choose **Ollama**, **llama.cpp**, **both**, or **External API only (OpenAI compatible)**. For each provider, choose an existing installation or a new local installation. If using both, choose the default. Then enter the first administrator's name, email, and password.

The installer installs web dependencies, imports the database schema, saves the selected provider settings, generates `config/config.php`, configures nginx, and checks the login page.

| Default | Value |
| --- | --- |
| Application directory | `/var/www/mara-lab` |
| Web port | `8081` |
| Database and database user | `maralab` |
| Login page | `http://YOUR_SERVER:8081/auth/login` |

The database password is generated automatically. Use the administrator email and password entered during setup to log in.

## Provider choices

- **External API only:** skips all local model-server installation, binary/model-directory checks and backend connection probes. After login, enter the external chat base URL/token in Settings → System, save, then test the catalogue and create a character. The installer does not collect API tokens. Image API settings are separate. This choice is suitable for a Pi using remote inference; it still installs the normal web/database dependencies. `--check-providers` checks the selection only in this mode, not remote API connectivity.

- **Existing Ollama:** enter the base URL, for example `http://127.0.0.1:11434`. The server must be reachable and respond to `/api/tags`. A remote Ollama server can also be used.
- **New Ollama:** runs the official Linux installer and enables `ollama.service`. Existing Ollama installations are not overwritten.
- **Existing llama.cpp:** enter a local `llama-server` executable, a GGUF model directory, and a URL such as `http://127.0.0.1:8082`. The web user, `www-data`, must be able to execute the binary and read the model directory and files, including access through their parent directories.
- **New llama.cpp:** builds a CPU `llama-server` with CMake using two build jobs. Sources and build output go under `/opt/mara-llama-WEBPORT`; GGUF files belong under `/var/lib/mara-llama-WEBPORT/models`. Mara starts the server when a model is selected.

**Backend installation does not download models.** Download an Ollama model separately, or place GGUF files in the configured llama.cpp directory. GPU setup is a separate task.

The web port and llama.cpp port must differ: for example, Mara on **8081** and llama.cpp on **8082**.

## Checks and separate test installations

On a system with PHP CLI and the existing backend dependencies installed, check provider settings without creating an application or database:

```bash
sudo bash install/install.sh --check-providers
```

To create a separate test application:

```bash
sudo bash install/install.sh \
  --dir /var/www/mara-lab-test \
  --database maralab_test \
  --port 8083
```

This uses a new application directory, database, and web port. System packages and any selected existing model backend are shared with other applications on the machine.

Optional `--with-memgine` connects Mara to an existing Memgine memory API. The installer
asks for its base URL (default `http://127.0.0.1:8079`), API key and search timeout
(default 4000 ms). You can also configure these later in Settings → Memory.
Memory starts disabled when no API key is provided. Enable memory for the
models that should use it. Install Memgine and its extractor separately.

Optional `--with-audio-tools` installs ffmpeg and eSpeak NG. Other speech services and models need separate setup.

## MaraImg and image backends

MaraImg is included in the web application. Forge and Qwen Image 2.1
(via stable-diffusion.cpp), their dependencies and model weights require
separate installation. Configure the backend URLs in Mara Lab settings.

The installer installs the service-control helper for `www-data`. It does
not create Forge or Qwen systemd units; local service controls require the
corresponding `sd-forge.service` or `qwen-image.service` to be configured.
Remote backends can be used through their APIs, but local service controls
do not manage remote servers.

### External image APIs (including Raspberry Pi)

MaraImg Settings includes an **External image API** card. Select OpenAI-compatible
or Venice, set the API base URL/token and save. No local image backend or GPU is
needed. The external image token is separate from the chat token. Missing
settings are inserted on save, so existing installations need no SQL migration.
Generation and one-image editing use the existing gallery. See
[External image API](../docs/EXTERNAL_IMAGE_API.md) for supported fields, model
selection, request formats, limits and explicit per-image batching.

### Configurable Qwen server launch (optional, local systemd service)

After installing/updating the Mara service helper with `sudo bash install/services.sh`,
an administrator can opt in for an existing compatible `qwen-image.service`:

```bash
sudo /usr/bin/python3 -I install/mara-qwen-launch.py enable
```

This supports a simple/exec service without existing drop-ins, with a non-root
service user and a literal absolute sd-server ExecStart, an explicit scalar VRAM
limit, and the supported Qwen Image 2.1 model-args syntax. Unsupported layouts
are refused. The existing model paths, port, user, working directory and other
unmanaged options are preserved. The installer installs a root-owned launcher,
a private-to-this-host configuration and a systemd drop-in; it reloads unit
definitions, but **does not stop or start** the running backend.

The MaraImg Qwen card can then save a VRAM budget, CPU offload, diffusion Flash
Attention, prefix KV-cache, cache type, random number generator (RNG) and detailed logging. The root-owned
configuration is validated again by the narrowly scoped service helper; no
user-controlled shell code or path is accepted. Changes take effect on the next
manual stop/start. Restore defaults loads the original unit's values into the
form; save to persist them. The application timeout is independent and stored
in the database.

For existing managed Qwen installations from the previous Mara launch-setting
version, run the root-only upgrade (not enable again), then refresh the service
helper:

```bash
sudo /usr/bin/python3 -I install/mara-qwen-launch.py upgrade
sudo bash install/services.sh
```

The upgrade verifies the previous launcher, backs up the old launcher and
configuration under /var/backups, and migrates an existing explicit --rng
argument into the setting. Otherwise Automatic omits --rng and preserves the
server default. Existing launch settings are preserved; no restart occurs.
The original explicit RNG, if any, is the restore-default value. The new
launcher can read legacy configurations, and its six-value helper path preserves
the currently selected RNG for old clients.

To revert the integration, stop generating first, move the managed drop-in,
configuration and launcher into a root-only backup directory, run
`sudo systemctl daemon-reload` and restart Qwen when ready. Do not remove the
original service file. The original ExecStart is then used again.

### Configurable Forge launch (optional, local systemd service)

After updating the service helper, enable the existing `sd-forge.service`:

```bash
sudo bash install/services.sh
sudo /usr/bin/python3 -I install/mara-forge-launch.py enable
```

This supports a simple/exec non-root service without drop-ins that directly runs
bash webui.sh in its Forge working directory. It verifies all managed option
names in the installed backend/args.py. The installer preserves webui-user.sh,
the unit, the original CLI arguments such as port/API settings, and the service
user. Literal COMMANDLINE_ARGS are supported; conflicting managed or legacy
optimization flags in them are refused rather than silently overridden.
The wrapper passes the saved optimization flags as separate argv entries to
webui.sh, which forwards them to launch.py. The existing user script continues
to control other settings. No service is restarted by installation or saving.
Select one VRAM, attention and upcast mode each; auto adds no flags. Other
supported switches can be selected independently. Restore defaults loads the
initial unit settings; save to persist them. The real effect depends on the
installed Forge, GPU and model. The same revert procedure as Qwen applies to
`sd-forge.service.d/90-mara-image.conf`, `forge-launch.json` and
`mara-forge-launch.py`.

The generated nginx configuration sets `fastcgi_read_timeout 3660s`.
In the MaraImg Settings tab an administrator can save separate generation
timeouts for Qwen (default 1800 seconds) and Forge (default 600 seconds),
from 120 to 3600 seconds in 60-second steps. The setting also applies to
Forge upscaling. The PHP processing allowance is the selected timeout
plus 30 seconds. No backend restart is needed; chat-tool timeouts are
configured independently.
For an existing deployment, adjust the active nginx PHP location to
`fastcgi_read_timeout 3660s`, validate with `nginx -t` and reload nginx.
A configured PHP-FPM `request_terminate_timeout` must be disabled or
long enough for these requests. These system-level settings cannot be
changed by the web UI.

## Status and troubleshooting

Fresh application/database installation with an existing llama.cpp backend has been tested on a Raspberry Pi 4. New backend installation on a clean system remains to be validated. Installer prompts and messages are in English.

The installer refuses conflicting targets and does not upgrade existing installations. Logs are written to `/var/log/mara-lab-WEBPORT-install-TIMESTAMP.log`. Failed installations can leave packages, backend files, an application directory, or a partially created database behind; inspect the log and created resources before retrying. There is no complete automatic rollback.

For manual configuration, see [config/config_example.php](../config/config_example.php). Keep the real `config.php`, which contains database credentials, out of Git.

## Source version and updates

This installer copies the **source tree containing install/install.sh**. It does not
fetch the application from GitHub during installation. A clean, up-to-date clone
therefore supplies the current Mara code without needing a new installer release
for every UI or tool change. Backend installation can download its own sources.

Update the source clone before installing:

```bash
git status --short --branch
git pull --ff-only
```

Keep local changes: if Git reports modifications or divergence, review them before
pulling. Do not reset the working tree. A separate clone is also suitable.
The installed `install/INSTALLED_SOURCE.txt` records the source commit and whether
tracked local changes were present. Local installer patches count as changes.

Change the installer when dependencies, permissions, service setup or initial
schema/settings change. Fresh-install schema.sql must be maintained alongside
application database changes. Existing-install migrations are a different task:
**do not re-import schema.sql into an existing database or run all historical
migrations blindly**. Some migrations are already included in the fresh schema.
This installer is still fresh-install only, not an automatic updater.

For the Raspberry Pi with older deployments on 8081 and 8083, use a separate target:

```bash
sudo bash install/install.sh --dry-run --dir /var/www/mara-lab-current --database maralab_pi --port 8085
sudo bash install/install.sh --dir /var/www/mara-lab-current --database maralab_pi --port 8085
```

Choose existing llama.cpp and the local paths, e.g.
`/home/platon/llama.cpp/build/bin/llama-server` and `/home/platon/models`.
The installer checks access as www-data; it does not change home-directory
permissions automatically. Do not make a whole private home world-readable.
The selected backend port (e.g. 8082) must be available when Mara starts a model.
Stop a manually started llama-server before selecting a model in Mara: different
applications must not simultaneously control the same server. On a 2 GB Pi start
with one small model, context 2048, parallel 1, GPU layers 0 and four CPU threads.
Keep heavy optional services on another machine if needed.

This creates a **new empty Mara database and new administrator**, not a copy of
old conversations, model settings or API tokens. Older web applications keep their
separate directories, databases and ports. Packages and the root-owned service
helper are system-wide and may be updated by installation. Logs describe failed
steps; there is no complete automatic rollback. This workflow has not yet been
retested end-to-end on the current Pi.

## Optional features after installation

- Python 3 and coreutils are base dependencies for the built-in CAD tool.
- Memgine is external; install/configure it separately or point Mara to another
  host using its existing API URL and key settings. Without a key, the basic local
  Library supports uploads, tags and manual descriptions. Automated analysis and
  semantic retrieval require the compatible remote service. This installer does not install Memgine.
- Trefle and OpenFarmPlanner need tokens in per-model tool settings. Other public
  APIs still need outbound internet access.
- OpenPlantDB requires a separately downloaded local snapshot:
  `sudo -u www-data python3 scripts/update_openplantdb.py` from the installed
  application root. It is not downloaded by the base installer.
- PDF/Office chat document conversion requires the separate
  `/opt/mara-markitdown/bin/python` environment. Plain text does not require that
  converter. The installer does not install this optional Python environment.
- Generated images, runtime logs, caches and local credentials are excluded from
  copying sources. Runtime directories are recreated with web-user permissions.

## Optional MCP client

Use `--with-mcp-client` for a fresh installation, or run
`sudo bash install/mcp-client.sh` from an existing source/install tree. This adds
the separate `/opt/mara-mcp` Python SDK environment; it does not install an MCP
server or alter a STACON environment. Then enable `mcp_connect` for a model and
configure its server URL, private key and explicitly allowed remote tool names.
See [MCP_CLIENT.md](../docs/MCP_CLIENT.md) for STACON setup and current limits.

## Basic Library on small machines

Without a Memgine key, Library now stores private files locally under
`var/library/`, with uploads, downloads, tags and manual descriptions.
The installer creates the web-worker-owned directory. Automatic analysis and
semantic search still require Memgine; see `docs/LOCAL_LIBRARY.md` for limits,
backups and the separate local/remote storage behavior.

The general Settings page also exposes the existing shared external image API
URL/token and exact chat image model ID; it uses the same configuration as MaraImg.

## Additional user accounts

After installation, run `sudo bash scripts/create-user.sh` from the application
root, in an interactive terminal. It prompts privately for the account data and
creates an ordinary user, never an administrator. The helper uses existing DB
credentials and does not require phpMyAdmin. See
[active-user context and accounts](../docs/ACTIVE_USER_ACCOUNTS.md).

## Browser text-to-speech

Browser speech synthesis requires no additional Pi package, speech service or
model download. It is offered automatically in Voice management and the Voices
provider selector. Save a browser voice profile and assign it to a model.
The existing voices table stores its parameters; no schema migration is needed.
Available voices come from the viewing device, not the server.
See [browser speech](../docs/BROWSER_SPEECH.md).

## Optional Edge online speech

After installing/updating the application, run `sudo bash install/edge-tts.sh`
from its root. This installs the isolated optional SDK environment; it does not
run a daemon or download model weights. Then test the catalogue in Voice
management and create an Edge voice profile. Internet access is required and
this third-party integration is not an official Microsoft API. See
[Edge online setup](../docs/EDGE_ONLINE_SPEECH.md).
