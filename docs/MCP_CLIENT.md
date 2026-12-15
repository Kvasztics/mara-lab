# Mara MCP client — first integration

The mcp_connect capability connects to one configured **Streamable HTTP** MCP
server per model. The Python bridge uses the official MCP SDK 2.3.0; PHP keeps the
existing model/tool UI, tool runner, errors and raw-response diagnostics.

## Existing Ubuntu installation

Apply the patch to the maintained Mara repository, e.g. /var/www/html/maralab, then:

```bash
sudo bash /var/www/html/maralab/install/mcp-client.sh
```

This creates a root-owned SDK environment at /opt/mara-mcp, readable/executable by
www-data. It does not update the STACON .venv-api or any model environment. It
installs python3-venv and pinned MCP/jsonschema packages. If an unknown directory
already exists at that path, the helper refuses to overwrite it. A marked,
partially installed Mara SDK can be retried. Other dependencies are resolved by
pip; this is not a full transitive dependency lock.

Fresh installations may use `--with-mcp-client`; it is optional by default.
The SDK itself does not run as a daemon. The PHP process starts a bounded bridge
process for discovery and each call. There are no credentials in process arguments
or Python logs. Runtime diagnostics retain the actual credential-filtered MCP
reply; duplicate JSON text is omitted only from model context.

## Model settings

Enable Tools, add **mcp_connect**, click its chip and set:

- URL: `http://127.0.0.1:8091/mcp`
- Bearer/API key: the STACON **client key**, not the ENTSO-E token or SQL password.
- Allowed remote tools: `stacon_catalog,stacon_energy_query`
- Timeout: 30 seconds initially.

Save the model and reload the page (Ctrl+F5 after applying the code patch).
The saved key is not returned to the editor or model; leaving the password blank
preserves it. Explicit clearing removes it. No SQL migration is required because
this uses the existing model_tool_settings table and generic secret editor.

At each chat request, Mara discovers the server's tools, filters them by the
configured allowlist and registers their actual input schemas as normal provider
functions. Local names use a stable, provider-safe mcp_ENDPOINT_REMOTE_HASH alias;
remote names/descriptions remain visible in their definitions. The helper
mcp_connect can also list the catalogue or call an allowed tool by exact remote
name with arguments. No tool outside the configured list can be executed. An empty
allowlist exposes catalogue inspection only. Discovery errors appear in tool
feedback; old tools are not silently reused after a failed discovery.

Suggested first request:

> Use the STACON MCP tools to list the available metrics and their latest stored
> dates. Do not fetch live data. Report quality and observation dates accurately.

Then:

> Get the latest stored Hungarian day-ahead price observation through STACON MCP.
> Explain any incomplete coverage and distinguish observation date from retrieval.

The first dataset currently may be historical: that is not an API failure. Models
can still misinterpret data; use the raw tool-response panel to check them.

## Other servers and network access

Change the model's endpoint, API key and explicit allowed tool names to use
another compatible server. The helper lists available names as well as allowed
schemas. Clearing allowed tool names does not authorize all server tools.

HTTPS is accepted for remote endpoints. Plain HTTP is restricted to loopback
(127.0.0.1/localhost/::1). No URL credentials, query parameters or fragments are
allowed. Redirects and inherited proxy settings are disabled. The model cannot
supply an endpoint or a credential. For the Pi accessing the Ubuntu STACON service,
first create an SSH tunnel on the Pi, then use its loopback endpoint. The tunnel
must remain active; this patch does not install an automatic tunnel service.

This edition supports an optional preconfigured Bearer token and JSON/text MCP
results. It does not launch arbitrary stdio commands, perform OAuth login,
complete elicitation requests or automatically render remote media as chat cards.
Media blocks may be present in raw tool results, subject to the 256 KB limit.
Remote OAuth-only servers need a later authentication extension. Read-only
annotations are hints, not permission guarantees; explicitly authorize only tools
you intend to use. STACON separately enforces a read-only database account.

Limits: 20 allowed tools, 200 discoverable names over at most 10 catalogue pages,
24 KB per input schema and 256 KB per bridge request/reply. Oversized replies fail
explicitly; request fewer observations. External JSON-schema references are not
fetched. Literal argument values are validated, not coerced or invented. PHP empty
objects are preserved for zero-argument definitions; nested empty arrays are only
repaired to objects where the schema explicitly requires object type.

No CLI shell commands are taken from the model. The Python path is fixed to
/opt/mara-mcp/bin/python by default. An administrator may override the global
system.mcp_python setting; it is not a per-model executable path.

## Checks

```bash
php tests/mcp_client.php
php tests/mcp_registry.php
/opt/mara-mcp/bin/python tests/mcp_bridge.py -v
```

Tests exercise a real official-SDK HTTP server/client, authenticated subprocess
exchange, exact typed JSON, allowlists, schema validation, failure propagation,
PHP registry/model scopes, secret handling and duplicate-context removal. PHP
process spawning still needs a real deployment smoke test in Mara. No real STACON
key is embedded in the code or tests.
