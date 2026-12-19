#!/usr/bin/env bash
# Connects ChatGPT (OpenAI) and translates every published page into Spanish
# and Vietnamese only. Made to be run from a phone in the Acquia Cloud IDE:
#
#   bash scripts/translate-es-vi.sh
#
# 1. Asks for the OpenAI key (hidden as you paste it; not kept in the shell
#    history) and writes it to this environment's secrets file,
#    /mnt/files/<group>.<env>/secrets.settings.php, outside the repository.
#    Press Enter on an empty answer to keep the key already there.
# 2. Runs drush meck-canvas:ai-setup.
# 3. Starts drush meck-canvas:translate-now --all --languages=es,vi in the
#    background, so closing the browser does not stop it. Progress:
#    tail -f ~/translate-es-vi.log
set -euo pipefail
cd "$(dirname "$0")/.."

dir="/mnt/files/${AH_SITE_GROUP:-}.${AH_SITE_ENVIRONMENT:-}"
file="$dir/secrets.settings.php"
if [ -z "${AH_SITE_GROUP:-}" ] || [ ! -d "$dir" ]; then
  echo "No secrets folder here ($dir). Run this in the Acquia Cloud IDE." >&2
  exit 1
fi

read -rsp 'Paste the OpenAI key (starts with sk-), then Enter: ' key
echo
if [ -n "$key" ]; then
  case "$key" in
    sk-*) ;;
    *) echo "That does not look like an OpenAI key (it should start with sk-). Nothing changed." >&2; exit 1 ;;
  esac
  case "$key" in
    *"'"*|*"\\"*|*" "*) echo "The key has a character it cannot have. Nothing changed." >&2; exit 1 ;;
  esac
  [ -f "$file" ] || printf '<?php\n' > "$file"
  tmp="$(mktemp)"
  grep -v "key.key.openai" "$file" > "$tmp" || true
  printf "\$config['key.key.openai']['key_provider_settings']['key_value'] = '%s';\n" "$key" >> "$tmp"
  cat "$tmp" > "$file"
  rm -f "$tmp"
  chmod 600 "$file" 2>/dev/null || true
  unset key
  echo "Key saved in $file."
elif ! grep -q "key.key.openai" "$file" 2>/dev/null; then
  echo "No key given and none saved yet. Nothing changed." >&2
  exit 1
fi

drush cr >/dev/null
drush meck-canvas:ai-setup

nohup drush meck-canvas:translate-now --all --languages=es,vi > ~/translate-es-vi.log 2>&1 &
echo "Translating into Spanish and Vietnamese in the background."
echo "Progress: tail -f ~/translate-es-vi.log   (it ends with \"Queue empty\")"
