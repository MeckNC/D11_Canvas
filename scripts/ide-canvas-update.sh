#!/usr/bin/env bash
# Updates Drupal Canvas and re-makes our "Layers names" patch for the new
# release (Dec. 19, 2026).
#
#   bash scripts/ide-canvas-update.sh
#
# patches/canvas-layer-names.patch changes Canvas's built JavaScript, whose
# file name and short variable names change with every release, so the old
# patch cannot apply to a new one. The change itself is one expression: the
# Layers panel shows an item's own name (e.name) before its component type
# name. This script, run in the Cloud IDE:
# 1. makes a clean copy of GitHub's main (your ~/project is not touched);
# 2. takes the layer-names patch out of composer.json for the moment and
#    runs composer update drupal/canvas (the other Canvas patch stays);
# 3. finds the same expression in the new built file and writes a new
#    patch from the difference;
# 4. puts the patch back in composer.json, reinstalls Canvas to prove the
#    patch applies, and commits and pushes branch ide/canvas-update-<date>.
set -euo pipefail
cd "$(dirname "$0")/.."
repo="$(pwd)"
tmp="$(mktemp -d)"
trap 'git -C "$repo" worktree remove --force "$tmp/wt" 2>/dev/null || true; rm -rf "$tmp"' EXIT
stamp="$(date +%Y%m%d-%H%M)"
branch="ide/canvas-update-$stamp"

echo "1/5 Clean copy of main..."
git fetch -q origin main
git worktree prune
git worktree add -q -b "$branch" "$tmp/wt" origin/main
cd "$tmp/wt"
patch_key="Show each item's own name in the Layers panel"
patch_file="patches/canvas-layer-names.patch"

echo "2/5 composer update drupal/canvas (layer-names patch off for now)..."
php -r '
$f = "composer.json"; $c = json_decode(file_get_contents($f), true);
unset($c["extra"]["patches"]["drupal/canvas"][$argv[1]]);
file_put_contents($f, json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
' "$patch_key"
COMPOSER_MEMORY_LIMIT=-1 composer update drupal/canvas --no-interaction --no-progress 2>&1 | grep -v "^  - Downloading" | tail -15

echo "3/5 Re-making the layer-names patch for the new release..."
canvas="docroot/modules/contrib/canvas"
php "$repo/scripts/canvas-layer-names.php" "$canvas" "$patch_file" || { echo "Nothing pushed; tell Claude." >&2; exit 1; }

echo "4/5 Checking that the new patch applies..."
php -r '
$f = "composer.json"; $c = json_decode(file_get_contents($f), true);
$c["extra"]["patches"]["drupal/canvas"][$argv[1]] = $argv[2];
file_put_contents($f, json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
' "$patch_key" "$patch_file"
composer update --lock --no-interaction --no-progress >/dev/null 2>&1 || true
COMPOSER_MEMORY_LIMIT=-1 composer reinstall drupal/canvas --no-interaction --no-progress 2>&1 | grep -E "Applying|patch|Could not" || true
grep -qE 'return [A-Za-z_$]+\.name\|\|[A-Za-z_$]+\?\.\[[A-Za-z_$]+\]\?\.name\|\|`Component`' "$canvas"/ui/dist/assets/index-*.js || { echo "The new patch did not apply. Nothing pushed; tell Claude." >&2; exit 1; }

echo "5/5 Committing and pushing..."
git add -A
git -c user.name="Mike Taylor" -c user.email="Mike.Taylor@mecklenburgcountync.gov" \
  commit -q -m "Canvas $(sed -n "s/^version: '\(.*\)'/\1/p" "$canvas/canvas.info.yml"): update, and the Layers names patch made again for its built JavaScript"
git push -q -u origin "$branch"
echo "Done: pushed to branch $branch."
