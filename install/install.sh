#!/usr/bin/env bash
set -Eeuo pipefail
umask 027

SOURCE=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
DEST=/var/www/mara-lab
PORT=8081
DB=maralab
DRY=0
EXTRAS=0
CHECK_PROVIDERS=0
WITH_MEMGINE=0
WITH_MCP_CLIENT=0
MEMGINE_URL=
MEMGINE_KEY=
MEMGINE_TIMEOUT=4000
while (($#)); do
  case "$1" in
    --dry-run) DRY=1; shift ;;
    --check-providers) CHECK_PROVIDERS=1; shift ;;
    --with-memgine) WITH_MEMGINE=1; shift ;;
    --with-mcp-client) WITH_MCP_CLIENT=1; shift ;;
    --with-audio-tools) EXTRAS=1; shift ;;
    --dir|--port|--database)
      (($# >= 2)) || { echo 'Missing argument.' >&2; exit 1; }
      case "$1" in --dir) DEST=$2;; --port) PORT=$2;; --database) DB=$2;; esac
      shift 2 ;;
    --help) echo 'Usage: sudo bash install/install.sh [--dry-run] [--check-providers] [--dir /var/www/mara-lab] [--port 8081] [--database maralab] [--with-audio-tools] [--with-memgine] [--with-mcp-client]'; exit 0 ;;
    *) echo "Unknown option: $1" >&2; exit 1 ;;
  esac
done
die() { echo "ERROR: $*" >&2; exit 1; }
. "$SOURCE/install/providers.sh"
[[ $DEST =~ ^/var/www/[a-zA-Z0-9_-]+$ ]] || die 'The destination must be a new directory under /var/www/DIRECTORY_NAME.'
[[ $DB =~ ^[a-z][a-z0-9_]{0,31}$ ]] || die 'Invalid database name.'
[[ $PORT =~ ^[0-9]{1,5}$ ]] || die 'Invalid port.'
PORT=$((10#$PORT))
((PORT >= 1024 && PORT <= 65535)) || die 'The port must be between 1024 and 65535.'
[[ -r /etc/os-release ]] || die 'Cannot identify the operating system.'
. /etc/os-release
[[ $ID == debian && $VERSION_ID == 13 ]] || die 'This release supports Debian 13 only.'
ARCH=$(uname -m)
[[ $ARCH == aarch64 || $ARCH == x86_64 ]] || die "Unsupported architecture: $ARCH"
SITE="mara-lab-$PORT"
if ((CHECK_PROVIDERS == 0)); then
[[ ! -e $DEST && ! -L $DEST ]] || die "The destination already exists: $DEST"
[[ ! -e /etc/nginx/sites-available/$SITE && ! -L /etc/nginx/sites-enabled/$SITE ]] || die 'The nginx site configuration already exists.'
if command -v ss >/dev/null; then
  if ! PORT_LISTENERS=$(ss -H -ltn "sport = :$PORT"); then
    die 'Cannot inspect listening TCP ports. Check iproute2 and permissions before installing.'
  fi
  [[ -z $PORT_LISTENERS ]] || die 'The selected port is already in use.'
fi
fi
PACKAGES=(sudo iproute2 nginx mariadb-server php-fpm php-cli php-mysql php-curl php-mbstring php-xml python3 coreutils git ca-certificates curl)
((EXTRAS == 0)) || PACKAGES+=(ffmpeg espeak-ng)
((WITH_MCP_CLIENT == 0)) || PACKAGES+=(python3-venv)
echo "System: Debian $VERSION_ID / $ARCH"
echo "Destination: $DEST | port: $PORT | database: $DB"
if ((WITH_MEMGINE)); then
  echo 'Memory: connect to an existing Memgine API.'
else
  echo 'Memory: disabled until an API key is configured.'
fi
echo "Packages: ${PACKAGES[*]}"
if ((DRY)); then
  if command -v dpkg-query >/dev/null; then
    for package in "${PACKAGES[@]}"; do
      state=$(dpkg-query -W -f='${db:Status-Status}' "$package" 2>/dev/null || true)
      echo "$package: ${state:-missing}"
    done
  fi
  if ((EUID == 0)) && command -v mariadb >/dev/null && systemctl is-active --quiet mariadb; then
    [[ -z $(mariadb -N -e "SHOW DATABASES LIKE '$DB';") ]] || die 'The database already exists.'
  else
    echo 'Database conflicts will be checked during the actual installation.'
  fi
  echo 'Dry run complete: no changes were made.'
  exit 0
fi
((EUID == 0)) || die 'Run the actual installation with sudo.'
[[ -t 0 ]] || die 'Run this installer from an interactive terminal.'
collect_providers
if ((CHECK_PROVIDERS)); then
  command -v php >/dev/null || die 'PHP CLI is required for validation.'
  validate_providers
  echo "Provider validation complete: $PROVIDERS | default: $DEFAULT_PROVIDER. No changes were made."
  exit 0
fi
if [[ $LLAMA_ACTION == install ]]; then PACKAGES+=(build-essential cmake); fi
if [[ $OLLAMA_ACTION == install ]]; then PACKAGES+=(zstd); fi
read -r -p 'Initial administrator name: ' ADMIN_NAME
read -r -p 'Login email: ' ADMIN_EMAIL
read -r -s -p 'Login password (at least 8 characters): ' ADMIN_PASS; echo
read -r -s -p 'Repeat password: ' ADMIN_CONFIRM; echo
[[ -n $ADMIN_NAME && ${#ADMIN_NAME} -le 32 ]] || die 'The name must contain 1 to 32 characters.'
[[ $ADMIN_EMAIL == *@*.* && ${#ADMIN_EMAIL} -le 64 ]] || die 'Invalid email address.'
[[ ${#ADMIN_PASS} -ge 8 && $ADMIN_PASS == "$ADMIN_CONFIRM" ]] || die 'The password is too short or the passwords do not match.'
unset ADMIN_CONFIRM
if ((WITH_MEMGINE)); then
  read -r -p 'Memgine API base URL [http://127.0.0.1:8079]: ' MEMGINE_URL
  MEMGINE_URL=${MEMGINE_URL:-http://127.0.0.1:8079}
  read -r -s -p 'Memgine API key: ' MEMGINE_KEY; echo
  [[ $MEMGINE_KEY =~ [^[:space:]] && ${#MEMGINE_KEY} -le 512 ]] || die 'Enter a nonempty Memgine API key.'
  read -r -p 'Memgine search timeout in milliseconds [4000]: ' MEMGINE_TIMEOUT
  MEMGINE_TIMEOUT=${MEMGINE_TIMEOUT:-4000}
  [[ $MEMGINE_TIMEOUT =~ ^[0-9]{3,6}$ ]] || die 'Invalid Memgine search timeout.'
  MEMGINE_TIMEOUT=$((10#$MEMGINE_TIMEOUT))
  ((MEMGINE_TIMEOUT >= 300 && MEMGINE_TIMEOUT <= 120000)) || die 'Memgine search timeout must be 300–120000 ms.'
fi
LOG="/var/log/$SITE-install-$(date +%Y%m%d-%H%M%S).log"
exec > >(tee -a "$LOG") 2>&1
trap 'echo "Installation stopped at line $LINENO. Log: $LOG. Check any newly created files and database before running the installer again."' ERR
apt-get update
apt-get install -y "${PACKAGES[@]}"
systemctl enable --now mariadb php8.4-fpm nginx
[[ -S /run/php/php8.4-fpm.sock ]] || die 'A PHP 8.4 FPM socket missing.'
# Check all conflicts before copying the application.
[[ -z $(mariadb -N -e "SHOW DATABASES LIKE '$DB';") ]] || die 'The database already exists.'
[[ -z $(mariadb -N -e "SELECT User FROM mysql.user WHERE User='$DB';") ]] || die 'The database user already exists.'
nginx -t
validate_providers
install_providers
bash "$SOURCE/install/services.sh" www-data
if ((WITH_MCP_CLIENT)); then bash "$SOURCE/install/mcp-client.sh" --skip-packages; fi
install -d -m 0755 "$DEST"
# Copy application sources, never local credentials, runtime data or generated media.
tar -C "$SOURCE" --exclude=.git --exclude=config/config.php --exclude=.env --exclude='.env.*' \
  --exclude=var --exclude=uploads --exclude=node_modules --exclude=vendor \
  --exclude=__pycache__ --exclude='*.pyc' --exclude='*.log' --exclude='*.sql.gz' \
  --exclude=maralab.sql --exclude=public/genimages --exclude=public/gensongs \
  --exclude='public/assets/img/models/portrait_*' --exclude='public/assets/img/models/.upload*' \
  -cf - . | tar -C "$DEST" -xf -
{
  printf 'Installed at (UTC): %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  if git -c safe.directory="$SOURCE" -C "$SOURCE" rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    printf 'Source commit: %s\n' "$(git -c safe.directory="$SOURCE" -C "$SOURCE" rev-parse HEAD)"
    if [[ -n $(git -c safe.directory="$SOURCE" -C "$SOURCE" status --porcelain --untracked-files=no) ]]; then
      echo 'Source state: includes local tracked modifications (for example an installer patch).'
    else
      echo 'Source state: clean tracked files.'
    fi
  else
    echo 'Source commit: unavailable (source archive).'
  fi
} > "$DEST/install/INSTALLED_SOURCE.txt"
printf '%s\0%s\0%s\0%s\0%s\0%s\0%s\0%s\0%s\0%s\0%s\0%s' \
  "$ADMIN_NAME" "$ADMIN_EMAIL" "$ADMIN_PASS" "$PROVIDERS" "$DEFAULT_PROVIDER" \
  "$OLLAMA_URL" "$LLAMA_URL" "$LLAMA_BINARY" "$LLAMA_MODELS" \
  "$MEMGINE_URL" "$MEMGINE_KEY" "$MEMGINE_TIMEOUT" |
  php "$DEST/install/setup.php" "$DEST" "$DB"
unset ADMIN_PASS MEMGINE_KEY
chown -R root:www-data "$DEST"
find "$DEST" -type d -exec chmod 0755 {} +
find "$DEST" -type f -exec chmod 0644 {} +
chmod 0640 "$DEST/config/config.php"
install -d -o www-data -g www-data -m 0750 "$DEST/var/log" "$DEST/var/run" "$DEST/var/cache" "$DEST/var/tmp"
install -d -o www-data -g www-data -m 0700 "$DEST/var/cad"
install -d -o www-data -g www-data -m 0700 "$DEST/var/library"
chown -R www-data:www-data "$DEST/var/cad"
find "$DEST/var/cad" -type d -exec chmod 0700 {} +
find "$DEST/var/cad" -type f -exec chmod 0600 {} +
install -d -o www-data -g www-data -m 0755 "$DEST/public/genimages"
chown -R www-data:www-data "$DEST/public/assets/img/models"
cat > "/etc/nginx/sites-available/$SITE" <<EOF
server {
    listen $PORT;
    listen [::]:$PORT;
    server_name _;
    root $DEST/public;
    index index.php;
    client_max_body_size 32m;
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location = /index.php {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_read_timeout 3660s;
    }
    location ~ \.php\$ { return 404; }
    location ~ /\. { deny all; }
}
EOF
ln -s "/etc/nginx/sites-available/$SITE" "/etc/nginx/sites-enabled/$SITE"
if ! nginx -t; then
  rm -- "/etc/nginx/sites-enabled/$SITE"
  die 'The new nginx configuration is invalid; it was not loaded.'
fi
systemctl reload nginx
CODE=$(curl --silent --output /dev/null --write-out '%{http_code}' "http://127.0.0.1:$PORT/auth/login")
[[ $CODE == 200 ]] || die "Login page validation failed: HTTP $CODE"
echo "Ready: http://$(hostname).local:$PORT/auth/login"
echo "Login: $ADMIN_EMAIL | log: $LOG"
echo "Providers: $PROVIDERS | default: $DEFAULT_PROVIDER"
echo 'Optional integrations (Memgine, API tokens, OpenPlantDB snapshot and document conversion) require separate setup; see install/README.md.'
echo 'Backend installation does not download a model. Download a model for Ollama, or place a GGUF file in the configured llama.cpp model directory.'
