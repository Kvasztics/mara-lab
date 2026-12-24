#!/usr/bin/env bash
set +x
set -euo pipefail
[[ -t 0 ]] || { echo 'Run this helper in an interactive SSH terminal.' >&2; exit 1; }
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
IFS= read -r -p 'Név / megszólítás (legfeljebb 32 karakter): ' task_account_name
IFS= read -r -p 'Bejelentkezési e-mail: ' task_account_email
IFS= read -r -s -p 'Jelszó (8–72 bájt): ' task_account_password
printf '\n'
IFS= read -r -s -p 'Jelszó újra: ' task_account_confirmation
printf '\n'
[[ "$task_account_password" == "$task_account_confirmation" ]] || { echo 'A két jelszó nem egyezik.' >&2; exit 1; }
printf '%s\n' "$task_account_name" "$task_account_email" "$task_account_password" | php "$SCRIPT_DIR/create-user.php" --stdin
unset task_account_password task_account_confirmation
