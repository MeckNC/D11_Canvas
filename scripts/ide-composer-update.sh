#!/usr/bin/env bash
# Updates Drupal modules with Composer and sends the result to GitHub
# (Dec. 19, 2026).
#
#   bash scripts/ide-composer-update.sh drupal/redirect drupal/linkit ...
#
# My workspace cannot reach packages.drupal.org; the Cloud IDE can. This
# script, run in the IDE:
# 1. makes a clean copy of GitHub's main in a temporary folder (your
#    ~/project, with its own changes, is not touched);
# 2. runs composer update for the packages named (with their dependencies,
#    within composer.json's version limits; patches are applied, and a
#    patch that no longer applies stops the script);
# 3. rebuilds the AI module's JavaScript when drupal/ai changed;
# 4. commits on a branch ide/composer-update-<date> as Mike Taylor and
#    pushes. Tell Claude, who reviews and merges it; the auto-sync then
#    brings it to the IDE and runs the database updates.
set -euo pipefail
[ $# -gt 0 ] || { echo "Name the packages, for example: drupal/redirect drupal/linkit" >&2; exit 1; }
cd "$(dirname "$0")/.."
repo="$(pwd)"
tmp="$(mktemp -d)"
trap 'git -C "$repo" worktree remove --force "$tmp/wt" 2>/dev/null || true; rm -rf "$tmp"' EXIT
stamp="$(date +%Y%m%d-%H%M)"
branch="ide/composer-update-$stamp"

echo "1/4 Clean copy of main..."
git fetch -q origin main
git worktree prune
git worktree add -q -b "$branch" "$tmp/wt" origin/main
cd "$tmp/wt"
ai_before="$(sed -n "s/^version: '\(.*\)'/\1/p" docroot/modules/contrib/ai/ai.info.yml docroot/modules/contrib/ai_ckeditor/ai_ckeditor.info.yml | tr '\n' ' ')"

echo "2/4 composer update $*..."
COMPOSER_MEMORY_LIMIT=-1 composer update "$@" --with-dependencies --no-interaction --no-progress 2>&1 | grep -v "^  - Downloading" | tail -60

ai_after="$(sed -n "s/^version: '\(.*\)'/\1/p" docroot/modules/contrib/ai/ai.info.yml docroot/modules/contrib/ai_ckeditor/ai_ckeditor.info.yml | tr '\n' ' ')"
if [ "$ai_before" != "$ai_after" ]; then
  echo "3/4 AI or AI CKEditor changed ($ai_before to $ai_after): rebuilding its JavaScript..."
  AI_ASSETS_TARGET="$tmp/wt" bash "$repo/scripts/build-ai-assets.sh"
else
  echo "3/4 AI unchanged."
fi

echo "4/4 Committing and pushing..."
git add -A
if git diff --cached --quiet; then
  echo "Nothing changed; nothing pushed."
  exit 0
fi
git -c user.name="Mike Taylor" -c user.email="Mike.Taylor@mecklenburgcountync.gov" \
  commit -q -m "composer update: $*"
git push -q -u origin "$branch"
echo "Done: pushed to branch $branch."
git diff --stat HEAD~1 -- composer.lock | tail -1
