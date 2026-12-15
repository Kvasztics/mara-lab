# Installing Mara Lab

The installer is an early test version for **Debian 13**, **ARM64 or x86_64**, and **systemd**. It creates a new Mara Lab installation from the source directory containing the script.

## Quick start

From the repository root:

```bash
sudo bash install/install.sh --dry-run
sudo bash install/install.sh
```

`--dry-run` checks the platform, target conflicts, and base package status without changing the system. It does not test provider connectivity.

During installation, choose **Ollama**, **llama.cpp**, or **both**. For each provider, choose an existing installation or a new local installation. If using both, choose the default. Then enter the first administrator's name, email, and password.

The installer installs web dependencies, imports the database schema, saves the selected provider settings, generates `config/config.php`, configures nginx, and checks the login page.

| Default | Value |
| --- | --- |
| Application directory | `/var/www/mara-lab` |
| Web port | `8081` |
| Database and database user | `maralab` |
| Login page | `http://YOUR_SERVER:8081/auth/login` |

The database password is generated automatically. Use the administrator email and password entered during setup to log in.

## Provider choices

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

The generated nginx configuration sets `fastcgi_read_timeout 630s`.
For an existing deployment, check this setting in the active nginx site
configuration and reload nginx after validation. Image requests use a
600-second backend timeout and allow 630 seconds for PHP processing.
A configured PHP-FPM `request_terminate_timeout` must also allow these
long-running requests.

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
  host using its existing API URL and key settings. Library operations require
  a configured compatible Memgine API. This installer does not install Memgine.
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
