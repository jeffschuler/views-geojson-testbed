# Shared by run.sh and lint.sh. Source it; don't run it.
#
# Sets the paths below, changes to the site root, and defines helpers for
# installing a version of views_geojson into the module clone and putting the
# clone back afterwards.

scripts="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
site="$(cd "$scripts/../../../../.." && pwd)"
repo="${VGJ_REPO:-$HOME/dev/views_geojson}"
clone="$site/web/modules/contrib/views_geojson"
out="$site/web/modules/custom/views_geojson_testbed/out"
self="$(basename "$0")"
cd "$site"

say() { printf '\n==> %s\n' "$*"; }
die() { printf '%s: %s\n' "$self" "$*" >&2; exit 1; }

# Prints the full commit hash for a ref, or WORKTREE.
resolve() {
  if [ "$1" = WORKTREE ]; then echo WORKTREE; return; fi
  git -C "$repo" rev-parse --verify --quiet "$1^{commit}" || die "not a commit in $repo: $1"
  # A local branch can lag behind upstream without anyone noticing. This
  # compares against the last fetch, so run git fetch first to be sure.
  local upstream
  if upstream=$(git -C "$repo" rev-parse --abbrev-ref --symbolic-full-name "$1@{upstream}" 2>/dev/null) \
    && [ "$(git -C "$repo" rev-parse "$1")" != "$(git -C "$repo" rev-parse "$upstream")" ]; then
    echo "$self: warning: $1 differs from its upstream $upstream (as of the last fetch)" >&2
  fi
}

# Describes a resolved ref for reports.
describe() {
  if [ "$1" = WORKTREE ]; then
    echo "WORKTREE (working tree of $(git -C "$repo" rev-parse --abbrev-ref HEAD) at $(git -C "$repo" rev-parse --short HEAD))"
  else
    git -C "$repo" log -1 --format='%h %s' "$1"
  fi
}

# Dies unless the module clone exists and has no changes.
require_clean_clone() {
  [ -d "$clone/.git" ] || die "module clone not found at $clone"
  [ -z "$(git -C "$clone" status --porcelain)" ] \
    || die "the module clone has changes; clean it first: git -C $clone status"
}

# Replaces the clone's files with a version of the module. The clone's git
# index and HEAD are left alone, so restore_clone() can put it back.
install() {
  git -C "$clone" ls-files -z | (cd "$clone" && xargs -0 rm -f)
  git -C "$clone" clean -fdq
  if [ "$1" = WORKTREE ]; then
    git -C "$repo" ls-files -z --cached --others --exclude-standard \
      | while IFS= read -r -d '' f; do
          case "$f" in AGENTS.md | CLAUDE.md | docs/*) continue ;; esac
          [ -e "$repo/$f" ] && printf '%s\0' "$f"
        done \
      | (cd "$repo" && tar -cf - --null -T -) \
      | tar -xf - -C "$clone"
  else
    git -C "$repo" archive "$1" | tar -xf - -C "$clone"
  fi
}

restore_clone() {
  git -C "$clone" checkout -q -- . && git -C "$clone" clean -fdq
}

ddev_running() {
  [ "$(ddev describe -j 2>/dev/null | python3 -c 'import json,sys; print(json.load(sys.stdin)["raw"]["status"])' 2>/dev/null)" = running ]
}

# Starts DDEV if it isn't running, and sets started=1 if it did.
started=0
ensure_ddev() {
  if ! ddev_running; then
    say "Starting DDEV"
    ddev start
    started=1
  fi
  ddev_running || die "DDEV isn't running"
}

drush() { ddev drush "$@"; }
