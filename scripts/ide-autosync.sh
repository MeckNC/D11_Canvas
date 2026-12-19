#!/usr/bin/env bash
# Keeps the Acquia Cloud IDE in step with GitHub, both ways.
#
#   bash scripts/ide-autosync.sh install   start now, and again whenever a
#                                          terminal opens (after the IDE
#                                          wakes up)
#   bash scripts/ide-autosync.sh status    running or not, and the last lines
#   bash scripts/ide-autosync.sh stop      stop it
#   bash scripts/ide-autosync.sh once      one round now, in this terminal
#   bash scripts/ide-autosync.sh uninstall stop, and do not start again
#
# Every 5 minutes, GitHub -> IDE:
#   - git fetch; when origin/main has new commits and the IDE is on main,
#     git pull --ff-only (never a merge, never a reset; changes you have not
#     committed are kept, and the pull is skipped if they would be
#     overwritten);
#   - composer install when composer.lock changed;
#   - drush updb -y and drush cr.
# Once a day (after 2 a.m.), IDE -> GitHub:
#   - the IDE's configuration to the branch ide/config-latest, only when it
#     changed (scripts/ide-config-snapshot.sh --latest, with its secret
#     check).
#
# Code is never pushed from the IDE: code changes go through pull requests.
# Nothing here runs drush cim. The log is ~/ide-autosync.log.
#
# The IDE stops this loop when it goes to sleep; "install" starts it again
# the next time a terminal opens.
set -uo pipefail
cd "$(dirname "$0")/.."
repo="$(pwd)"
pidfile="$HOME/.meck-ide-autosync.pid"
log="$HOME/ide-autosync.log"
stampfile="$HOME/.meck-ide-autosync.config-day"
interval="${MECK_AUTOSYNC_INTERVAL:-300}"
marker="# meck ide-autosync"

say() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*" >> "$log"; }

running() { [ -f "$pidfile" ] && kill -0 "$(cat "$pidfile")" 2>/dev/null; }

round() {
  cd "$repo" || return
  local branch before after
  branch="$(git rev-parse --abbrev-ref HEAD 2>/dev/null)"
  if ! git fetch -q origin main 2>>"$log"; then
    say "fetch failed (network or GitHub sign-in); will try again"
  elif [ "$branch" != "main" ]; then
    say "on branch $branch, not main: not pulling (git checkout main to resume)"
  elif [ "$(git rev-list --count HEAD..origin/main)" != "0" ]; then
    before="$(git rev-parse --short HEAD)"
    if git pull -q --ff-only origin main >>"$log" 2>&1; then
      after="$(git rev-parse --short HEAD)"
      say "pulled $before..$after: $(git log --format='%s' -1 | cut -c1-100)"
      if git diff --name-only "$before" "$after" | grep -qx 'composer.lock'; then
        say "composer.lock changed: composer install"
        composer install --no-interaction --no-progress >>"$log" 2>&1 || say "composer install failed"
      fi
      drush updb -y >>"$log" 2>&1 || say "drush updb reported a problem"
      drush cr >>"$log" 2>&1 && say "cache cleared" || say "drush cr failed"
    else
      say "pull skipped: local changes would be overwritten, or main has gone a different way (see git status)"
    fi
  fi
  # Once a day after 2 a.m.: the configuration to ide/config-latest.
  local today
  today="$(date +%Y-%m-%d)"
  if [ "$(date +%H)" -ge 2 ] && [ "$(cat "$stampfile" 2>/dev/null)" != "$today" ]; then
    if bash "$repo/scripts/ide-config-snapshot.sh" --latest >>"$log" 2>&1; then
      say "configuration snapshot checked (ide/config-latest)"
      echo "$today" > "$stampfile"
    else
      say "configuration snapshot failed (see above)"
      echo "$today" > "$stampfile"
    fi
  fi
}

loop() {
  echo $$ > "$pidfile"
  say "started (every ${interval}s)"
  trap 'say "stopped"; rm -f "$pidfile"; exit 0' TERM INT
  while true; do
    round
    sleep "$interval" &
    wait $!
  done
}

case "${1:-status}" in
  install)
    if [ "${AH_SITE_ENVIRONMENT:-}" != "ide" ]; then
      echo "Run this in the Acquia Cloud IDE." >&2
      exit 1
    fi
    if ! grep -qF "$marker" "$HOME/.bashrc" 2>/dev/null; then
      printf '\n%s\n[ -f "%s/scripts/ide-autosync.sh" ] && bash "%s/scripts/ide-autosync.sh" start-quiet\n' "$marker" "$repo" "$repo" >> "$HOME/.bashrc"
    fi
    "$0" start
    ;;
  start|start-quiet)
    if running; then
      [ "$1" = start ] && echo "Already running (pid $(cat "$pidfile")). Log: $log"
      exit 0
    fi
    nohup bash "$0" loop >/dev/null 2>&1 &
    disown
    [ "$1" = start ] && echo "Started: GitHub main -> IDE every $((interval / 60)) min, IDE configuration -> ide/config-latest daily. Log: $log"
    ;;
  loop)
    loop
    ;;
  once)
    round
    tail -n 15 "$log"
    ;;
  stop)
    if running; then
      kill "$(cat "$pidfile")" && echo "Stopped."
    else
      echo "Not running."
    fi
    ;;
  uninstall)
    "$0" stop
    if [ -f "$HOME/.bashrc" ]; then
      grep -vF "$marker" "$HOME/.bashrc" | grep -vF 'scripts/ide-autosync.sh" start-quiet' > "$HOME/.bashrc.tmp" && mv "$HOME/.bashrc.tmp" "$HOME/.bashrc"
    fi
    echo "Removed; it will not start again."
    ;;
  status)
    if running; then echo "Running (pid $(cat "$pidfile"))."; else echo "Not running."; fi
    [ -f "$log" ] && tail -n 10 "$log"
    ;;
  *)
    echo "Usage: bash scripts/ide-autosync.sh install|status|stop|once|uninstall" >&2
    exit 1
    ;;
esac
