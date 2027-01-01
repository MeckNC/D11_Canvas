#!/usr/bin/env bash
# Saves the IDE's live configuration to GitHub, so the repository records
# everything that was set up on the IDE by hand or with drush (modules turned
# on, languages, Canvas, AI and translation settings, menus, blocks).
#
#   bash scripts/ide-config-snapshot.sh
#   bash scripts/ide-config-snapshot.sh --latest   (Dec. 19, 2026: one
#     branch, ide/config-latest, replaced only when the configuration
#     changed; used by scripts/ide-autosync.sh once a day)
#
# What it does:
# 1. drush config:export into a temporary folder (the database is not
#    changed, and config/default is NOT overwritten).
# 2. Copies it to config/ide-snapshot/ on a new branch made from origin/main,
#    in a separate working folder, so the IDE's own checkout and any
#    uncommitted work are left alone.
# 3. Adds a list of the modules turned on and the languages.
# 4. Leaves out the value of settings that hold a key, checks for secrets and
#    stops without pushing if it finds one. Keys come
#    from the secrets file as overrides, which config:export never writes.
# 5. Commits and pushes the branch ide/config-snapshot-<date>.
#
# Nothing here imports config or changes the site. config/ide-snapshot/ is a
# record to compare against; nothing reads it.
set -euo pipefail
cd "$(dirname "$0")/.."
repo="$(pwd)"

if [ "${AH_SITE_ENVIRONMENT:-}" != "ide" ]; then
  echo "Run this in the Acquia Cloud IDE." >&2
  exit 1
fi

latest=0
[ "${1:-}" = "--latest" ] && latest=1
stamp="$(date +%Y%m%d-%H%M)"
branch="ide/config-snapshot-$stamp"
[ "$latest" = 1 ] && branch="ide/config-latest"
export_dir="$(mktemp -d)"
work="$(mktemp -d)/snapshot"
trap 'rm -rf "$export_dir"; git -C "$repo" worktree remove --force "$work" >/dev/null 2>&1 || true' EXIT

echo "1/5 Exporting the IDE's configuration..."
drush config:export --destination="$export_dir" -y >/dev/null

echo "2/5 Making branch $branch from origin/main..."
git fetch -q origin main
git worktree prune
git worktree add -q -B "$branch" "$work" origin/main
rm -rf "$work/config/ide-snapshot"
mkdir -p "$work/config/ide-snapshot/config"
cp "$export_dir"/*.yml "$work/config/ide-snapshot/config/"

echo "3/5 Listing modules and languages..."
drush pm:list --status=enabled --format=csv --fields=name,version > "$work/config/ide-snapshot/modules-enabled.csv"
drush php:eval 'foreach (\Drupal::languageManager()->getLanguages() as $l) { print $l->getId() . "," . $l->getName() . "\n"; }' > "$work/config/ide-snapshot/languages.csv"
drush status --fields=drupal-version,php-version,theme --format=yaml > "$work/config/ide-snapshot/status.yml"
cat > "$work/config/ide-snapshot/README.md" <<EOF
# IDE configuration snapshot

Exported from the Acquia Cloud IDE on $(date '+%B %-d, %Y at %H:%M') by
scripts/ide-config-snapshot.sh, from code at $(git -C "$repo" rev-parse --short HEAD)
($(git -C "$repo" rev-parse --abbrev-ref HEAD)).

A record of what was set up on the IDE, to compare with config/default and
to carry over to MEO. Nothing reads or imports this folder.

- config/: drush config:export of the IDE's active configuration
- modules-enabled.csv: modules turned on
- languages.csv: languages on the site
- status.yml: Drupal and PHP versions
EOF

echo "4/5 Checking for secrets..."
# A setting that holds a key is blanked in the copy (Jan. 1, 2027), so the rest
# can be saved. The check below still stops anything that is left.
secret='^([[:space:]]*(key_value|api_key|apikey|password|client_secret|secret|access_token|token):)[[:space:]]*.*[A-Za-z0-9_\-]{12,}.*$'
blanked="$(grep -rlE "$secret" "$work/config/ide-snapshot/config" || true)"
if [ -n "$blanked" ]; then
  echo "$blanked" | xargs sed -i -E "s/$secret/\\1 '(left out of this copy)'/"
  echo "Keys left out of: $(echo "$blanked" | xargs -n1 basename | tr '\n' ' ')"
fi
# An OpenAI-style key anywhere (not inside a word such as "task--"), or a
# secret-looking setting with a long value.
if grep -rInE "(^|[^A-Za-z0-9_-])sk-(proj-)?[A-Za-z0-9_]{20,}|^[[:space:]]*(key_value|api_key|apikey|password|client_secret|secret|access_token|token):[[:space:]]*['\"]?[A-Za-z0-9_\-]{12,}" "$work/config/ide-snapshot" > "$export_dir/hits.txt"; then
  echo "Possible secrets found; nothing was pushed. Files and lines (values hidden):" >&2
  cut -d: -f1,2 "$export_dir/hits.txt" >&2
  exit 1
fi

echo "5/5 Committing and pushing..."
git -C "$work" add config/ide-snapshot
if [ "$latest" = 1 ] && git fetch -q origin "+refs/heads/$branch:refs/remotes/origin/$branch" 2>/dev/null \
  && git -C "$work" diff --cached --quiet "origin/$branch" -- config/ide-snapshot/config config/ide-snapshot/modules-enabled.csv config/ide-snapshot/languages.csv; then
  echo "No configuration changes since the last snapshot; nothing pushed."
  exit 0
fi
git -C "$work" -c user.name="Mike Taylor" -c user.email="Mike.Taylor@mecklenburgcountync.gov" \
  commit -q -m "IDE configuration snapshot $stamp"
if [ "$latest" = 1 ]; then
  git -C "$work" push -q --force origin "$branch"
else
  git -C "$work" push -q -u origin "$branch"
fi
count="$(ls "$work/config/ide-snapshot/config" | wc -l | tr -d ' ')"
echo "Done: $count config files pushed to branch $branch."
