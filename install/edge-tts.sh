#!/usr/bin/env bash
set -euo pipefail
(( EUID == 0 )) || { echo 'Run with sudo.' >&2; exit 1; }
TARGET=/opt/mara-edge-tts
[[ ! -L "$TARGET" ]] || { echo 'Refusing a symlink target.' >&2; exit 1; }
if [[ -e "$TARGET" && ! -f "$TARGET/.mara-edge-tts" ]]; then
  echo 'An unknown environment already exists. No changes made.' >&2; exit 1
fi
apt-get update
apt-get install -y python3-venv ca-certificates
if [[ ! -e "$TARGET" ]]; then
  install -d -o root -g root -m 0755 "$TARGET"
  touch "$TARGET/.mara-edge-tts"
fi
python3 -m venv "$TARGET"
"$TARGET/bin/python" -m pip install --disable-pip-version-check 'edge-tts==7.4.2'
chown -R root:root "$TARGET"
chmod -R go-w "$TARGET"
find "$TARGET" -type d -exec chmod a+rx {} +
find "$TARGET" -type f -exec chmod a+r {} +
runuser -u www-data -- "$TARGET/bin/python" -I -c 'import edge_tts; print("Mara Edge online SDK ready.")'
echo 'No daemon or model weights installed. Test the live voice catalogue in Mara.'
