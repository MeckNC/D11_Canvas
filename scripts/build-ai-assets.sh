#!/usr/bin/env bash
# Builds the AI module's JavaScript assets and sends them to GitHub
# (Dec. 19, 2026: status report warnings "AI built assets" and
# "AI CKEditor assets").
#
#   bash scripts/build-ai-assets.sh
#
# The copy of drupal/ai in this repository has no package.json files, so
# the assets cannot be built from it. This script, run in the Cloud IDE
# (which can reach drupal.org and npm):
# 1. downloads the same AI release from drupal.org to a temporary folder;
# 2. runs npm ci and npm run build for ui/mdxeditor, ui/json-schema-editor
#    and modules/ai_ckeditor;
# 3. copies only the built files into a new branch ide/ai-assets-<date>
#    from origin/main (the module's .gitignore excludes them, so they are
#    added with -f), commits as Mike Taylor and pushes.
# Nothing in ~/project changes; the files arrive with the pull request.
#
# AI_ASSETS_TARGET=/path/to/checkout: build for the AI version in that
# checkout and copy the files there, without a branch or commit (used by
# scripts/ide-composer-update.sh).
set -euo pipefail
cd "$(dirname "$0")/.."
repo="$(pwd)"
module="docroot/modules/contrib/ai"
target="${AI_ASSETS_TARGET:-}"
version="$(sed -n "s/^version: '\(.*\)'/\1/p" "${target:-$repo}/$module/ai.info.yml")"
[ -n "$version" ] || { echo "Could not read the AI module version." >&2; exit 1; }
tmp="$(mktemp -d)"
trap 'git -C "$repo" worktree remove --force "$tmp/wt" 2>/dev/null || true; rm -rf "$tmp"' EXIT

echo "1/4 Downloading AI $version from drupal.org..."
curl -fsSL "https://ftp.drupal.org/files/projects/ai-$version.tar.gz" | tar xz -C "$tmp"
src="$tmp/ai"

echo "2/4 Building (npm ci, npm run build)..."
for dir in ui/mdxeditor ui/json-schema-editor modules/ai_ckeditor; do
  if [ -f "$src/$dir/package.json" ]; then
    echo "   $dir"
    (cd "$src/$dir" && npm ci --no-audit --no-fund --loglevel=error && npm run build --silent)
  elif [ -f "$src/package.json" ] && [ "$dir" != "modules/ai_ckeditor" ]; then
    echo "   $dir (from the module root)"
    (cd "$src" && npm ci --no-audit --no-fund --loglevel=error && npm run build --silent)
  else
    echo "   $dir: no package.json in the release; skipped" >&2
  fi
done

copied=0
if [ -n "$target" ]; then
  echo "3/3 Copying the built files into $target..."
  for built in ui/mdxeditor/dist ui/json-schema-editor/dist modules/ai_ckeditor/js/build; do
    if [ -d "$src/$built" ]; then
      rm -rf "$target/$module/$built"
      mkdir -p "$target/$module/$built"
      cp -R "$src/$built/." "$target/$module/$built/"
      git -C "$target" add -f "$module/$built"
      copied=$((copied + 1))
    fi
  done
  echo "Done: $copied built folder(s) for AI $version."
  exit 0
fi
echo "3/4 Copying the built files to a new branch..."
stamp="$(date +%Y%m%d-%H%M)"
branch="ide/ai-assets-$stamp"
git fetch -q origin main
git worktree prune
git worktree add -q -b "$branch" "$tmp/wt" origin/main
for built in ui/mdxeditor/dist ui/json-schema-editor/dist modules/ai_ckeditor/js/build; do
  if [ -d "$src/$built" ]; then
    mkdir -p "$tmp/wt/$module/$built"
    cp -R "$src/$built/." "$tmp/wt/$module/$built/"
    git -C "$tmp/wt" add -f "$module/$built"
    copied=$((copied + 1))
  fi
done
[ "$copied" -gt 0 ] || { echo "Nothing was built; nothing pushed." >&2; exit 1; }

echo "4/4 Committing and pushing..."
git -C "$tmp/wt" -c user.name="Mike Taylor" -c user.email="Mike.Taylor@mecklenburgcountync.gov" \
  commit -q -m "AI $version: built JavaScript assets (mdxeditor, json-schema-editor, ai_ckeditor)"
git -C "$tmp/wt" push -q -u origin "$branch"
echo "Done: $copied built folder(s) pushed to branch $branch."
