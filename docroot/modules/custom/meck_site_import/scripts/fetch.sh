#!/usr/bin/env bash
# Copies one live site's published pages into this sandbox, over SSH.
#
#   bash docroot/modules/custom/meck_site_import/scripts/fetch.sh bocc
#
# Reads only: nothing on the live site changes. Everything stays in
# ~/site-import/<site> on the sandbox, never in the repository (it is public).
#   export.txt   the pages as saved (export.php)
#   html/        each page as a visitor sees it, for the review screen
#   css/         the live site's stylesheets, for the review screen only
set -euo pipefail
site="${1:?Which site? For example: bocc}"
[[ "$site" =~ ^[a-z0-9]+$ ]] || { echo "A site key, such as bocc." >&2; exit 1; }
here="$(cd "$(dirname "$0")" && pwd)"
repo="$(cd "$here/../../../../.." && pwd)"
ssh_to="mecklenburgmeo.prod@mecklenburgmeoprod.ssh.prod.acquia-sites.com"
origin="$site-mecklenburgmeoprod.prod.acquia-sites.com"
case "$site" in
  county) live=https://www.mecknc.gov ;;
  parks) live=https://parkandrec.mecknc.gov ;;
  hlc) live=https://hl.mecknc.gov ;;
  afm) live=https://afm.mecknc.gov ;;
  *) live="$(php -r '$s = json_decode(file_get_contents($argv[1]), TRUE)["sites"]; foreach ($s as $x) { if ($x["key"] === $argv[2]) { echo $x["source"]; } }' "$repo/scripts/data/meo-sites.json" "$site")" ;;
esac
[ -n "$live" ] || { echo "No live address for $site." >&2; exit 1; }
host="${live#https://}"
dir="$HOME/site-import/$site"
mkdir -p "$dir/html" "$dir/css"
chmod 700 "$HOME/site-import"
opt=(-o BatchMode=yes -o StrictHostKeyChecking=yes -o ControlMaster=auto -o "ControlPath=$HOME/.ssh/cm-import" -o ControlPersist=60 -o ServerAliveInterval=30)

echo "1/3 Pages of $host..."
code="$(sed '1{/^<?php/d}' "$here/export.php" | base64 -w0)"
ssh -n "${opt[@]}" "$ssh_to" "cd /var/www/html && drush --uri=https://$origin php:eval \"eval(base64_decode('$code'));\"" 2>"$dir/errors.txt" | grep '^EX ' > "$dir/export.txt"
echo "$host" > "$dir/host.txt"
php -r '$n = []; foreach (file($argv[1]) as $l) { $d = json_decode(gzinflate(base64_decode(substr($l, 3))), TRUE); $n[$d["kind"]] = ($n[$d["kind"]] ?? 0) + 1; if ($d["kind"] === "node") { file_put_contents("php://stderr", $d["nid"] . "\t" . $d["alias"] . "\n"); } } echo json_encode($n), "\n";' "$dir/export.txt" 2> "$dir/pages.tsv"

echo "2/3 How each page looks..."
# curl runs on the live server, and checks the site's certificate.
{
  echo 'get() { curl -sL --max-time 40 --connect-to '"$host:443:$origin:443"' "$1" | base64 -w0; echo; }'
  while IFS=$'\t' read -r nid alias; do
    printf 'printf "%%s " %q; get %q\n' "$nid" "$live$alias"
  done < "$dir/pages.tsv"
} | ssh "${opt[@]}" "$ssh_to" 'bash -s' 2>>"$dir/errors.txt" | while read -r nid data; do
  [[ "$nid" =~ ^[0-9]+$ ]] && echo "$data" | base64 -d > "$dir/html/$nid.html"
done

echo "3/3 Stylesheets..."
grep -rhoE '<link[^>]+rel="stylesheet"[^>]*>' "$dir/html" | grep -oE 'href="/[^"]+"' | sed 's/^href="//; s/"$//; s/&amp;/\&/g' | sort -u > "$dir/css.txt" || true
{
  echo 'get() { curl -sL --max-time 40 --connect-to '"$host:443:$origin:443"' "$1" | base64 -w0; echo; }'
  while read -r path; do
    printf 'printf "%%s " %q; get %q\n' "$(echo -n "$path" | md5sum | cut -c1-32)" "$live$path"
  done < "$dir/css.txt"
} | ssh "${opt[@]}" "$ssh_to" 'bash -s' 2>>"$dir/errors.txt" | while read -r name data; do
  [[ "$name" =~ ^[0-9a-f]{32}$ ]] && echo "$data" | base64 -d > "$dir/css/$name.css"
done
ssh "${opt[@]}" -O exit "$ssh_to" 2>/dev/null || true
echo "Done: $(ls "$dir/html" | wc -l) pages, $(ls "$dir/css" | wc -l) stylesheets, $(du -sh "$dir" | cut -f1). In $dir."
