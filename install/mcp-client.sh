#!/usr/bin/env bash
set -Eeuo pipefail
umask 022
((EUID == 0)) || { echo 'Run with sudo.' >&2; exit 1; }
[[ $# == 0 || ( $# == 1 && $1 == --skip-packages ) ]] || { echo 'Usage: mcp-client.sh [--skip-packages]' >&2; exit 1; }
SOURCE=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
PREFIX=/opt/mara-mcp
[[ ! -L $PREFIX ]] || { echo 'Refusing a symbolic-link SDK directory.' >&2; exit 1; }
if [[ -e $PREFIX && ! -f $PREFIX/MARA_MCP_CLIENT ]]; then
  echo '/opt/mara-mcp exists without a Mara marker; inspect it before proceeding.' >&2; exit 1
fi
if [[ $# == 0 ]]; then
  apt-get update
  apt-get install -y python3-venv ca-certificates
fi
python3 -c 'import sys; sys.exit(0 if sys.version_info >= (3,11) else 1)' || { echo 'Python 3.11+ is required.' >&2; exit 1; }
install -d -o root -g root -m 0755 "$PREFIX"
printf '%s\n' 'Mara MCP client SDK' > "$PREFIX/MARA_MCP_CLIENT"
python3 -m venv "$PREFIX"
"$PREFIX/bin/python" -m pip install -r "$SOURCE/mcp-requirements.txt"
chown -R root:root "$PREFIX"
find "$PREFIX" -type d -exec chmod 0755 {} +
find "$PREFIX" -type f -exec chmod go+r,go-w {} +
"$PREFIX/bin/python" -c 'import importlib.metadata; print("Mara MCP SDK ready:", importlib.metadata.version("mcp"))'
echo 'No API keys were saved and no service was started. Enable mcp_connect in the model settings.'
