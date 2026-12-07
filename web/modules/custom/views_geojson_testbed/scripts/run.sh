#!/usr/bin/env bash
# Compares module output between two versions of views_geojson in one step.
#
#   run.sh <old-ref> <new-ref>
#
# Each ref is a commit, branch or tag in the module repo, or WORKTREE for its
# working tree including uncommitted and untracked files. The repo defaults to
# ~/dev/views_geojson; set VGJ_REPO to use another.
#
# The script snapshots the database, installs each version into the module
# clone, captures its output, and compares the two. Afterwards it always
# restores the database and the clone, even when a step fails or is
# interrupted. Run it from anywhere.
set -euo pipefail

usage() { echo "usage: $(basename "$0") <old-ref> <new-ref>" >&2; exit 2; }
[ $# -eq 2 ] || usage

source "$(dirname "$0")/lib.sh"
snapshot=vgj-run

# --- Checks before anything changes -----------------------------------------

old=$(resolve "$1")
new=$(resolve "$2")
require_clean_clone
ensure_ddev

ddev snapshot --list 2>/dev/null | grep -qw "$snapshot" \
  && die "snapshot '$snapshot' already exists, probably from an interrupted run. Restore it with 'ddev snapshot restore $snapshot' if the database needs it, then delete it with 'ddev snapshot --cleanup --name $snapshot -y'"
[ "$(drush php:eval "echo (int) \Drupal::moduleHandler()->moduleExists('views_geojson_testbed');")" = 0 ] \
  || die "views_geojson_testbed is enabled, so the database isn't in its base state"

# --- Cleanup, which runs however the script exits ---------------------------

snapshotted=0
cleanup() {
  local status=$?
  trap - EXIT INT TERM
  set +e
  say "Cleaning up"
  local ok=1
  if [ $snapshotted = 1 ]; then
    if ddev snapshot restore "$snapshot"; then
      ddev snapshot --cleanup --name "$snapshot" -y >/dev/null
    else
      ok=0
      echo "!! Restoring the database failed. Snapshot '$snapshot' was kept; restore it by hand." >&2
    fi
  fi
  restore_clone || { ok=0; echo "!! Restoring the module clone failed: git -C $clone status" >&2; }
  ddev mutagen sync
  drush cr >/dev/null 2>&1
  local config
  config=$(drush config:status 2>&1)
  if ! grep -q 'No differences' <<<"$config"; then
    ok=0
    printf '!! config:status reports differences:\n%s\n' "$config" >&2
  fi
  [ -z "$(git -C "$clone" status --porcelain)" ] || { ok=0; echo "!! The module clone still has changes." >&2; }
  if [ $ok = 1 ]; then
    echo "Database, module clone and config are back in their base state."
  fi
  if [ $started = 1 ]; then ddev stop; fi
  [ $ok = 1 ] || status=1
  exit $status
}
trap cleanup EXIT
trap 'exit 130' INT TERM

# --- The run ----------------------------------------------------------------

say "Snapshotting the database as '$snapshot'"
ddev snapshot --name "$snapshot"
snapshotted=1
ddev_running || die "DDEV stopped after the snapshot"

say "Enabling the testbed module and adding test content"
drush en -y views_geojson_testbed
drush php:script web/modules/custom/views_geojson_testbed/scripts/setup.php

say "Capturing old: $(describe "$old")"
install "$old"
ddev mutagen sync
drush updb -y
"$scripts/capture.sh" old

say "Capturing new: $(describe "$new")"
install "$new"
ddev mutagen sync
drush updb -y
"$scripts/capture.sh" new

say "Comparing"
{
  echo "old: $(describe "$old")"
  echo "new: $(describe "$new")"
  echo
  "$scripts/compare.py" old new
} | tee "$out/compare.txt"
echo
echo "Summary: $(grep -cE '^SAME' "$out/compare.txt") same, $(grep -cE '^(DIFF|MISSING|NEW)' "$out/compare.txt") different, missing or new. Report saved to $out/compare.txt."
