#!/usr/bin/env bash
# Server-side deploy helper: run from the app root over SSH.
set -euo pipefail
cd "$(dirname "$0")/.."

# Deploy exactly the commit CI tested (DEPLOY_SHA, passed by deploy.yml), or the
# tip of main when run by hand. --ff-only: a SHA older than HEAD is a no-op, never
# a rollback. Checked here, while the app is still up: a SHA this server does not
# have even after the fetch, or a server tree that diverged from it, exits before
# `artisan down` instead of leaving the app in 503.
git fetch origin main
target="${DEPLOY_SHA:-origin/main}"
if ! git cat-file -e "${target}^{commit}" 2>/dev/null; then
  echo "✗ $target is not a commit this server has, even after fetching main. Nothing changed; the app stays up."
  exit 1
fi
if ! git merge-base --is-ancestor HEAD "$target" && ! git merge-base --is-ancestor "$target" HEAD; then
  echo "✗ The server tree ($(git rev-parse --short HEAD)) diverged from $target: no fast-forward. Nothing changed; the app stays up."
  exit 1
fi

# From here on the app is dark, so ANY failure must bring it back (same trap as
# nexoevents' deploy.sh). Without it, `set -e` aborting on a dirty tracked file,
# a failed composer install or a bad migration exits before `artisan up` and
# leaves the site in maintenance mode until someone runs it by hand.
cleanup() {
    code=$?
    if [ "$code" -ne 0 ]; then
        echo
        echo "✗ Deploy failed (exit $code). Bringing the app back up rather than leaving it dark."
        php artisan up || true
    fi
    exit "$code"
}
trap cleanup EXIT

php artisan down --retry=30 || true

git merge --ff-only "$target"
# --no-scripts: shared hosts often disable proc_open, which Composer
# needs to run post-install scripts; we run package:discover directly.
composer install --no-dev --optimize-autoloader --no-interaction --no-scripts
php artisan package:discover --ansi
php artisan migrate --force
# Instance identity for the legal pages (nexo-ui standard). These are NOT secrets
# — a name and a public contact address — but they are per-instance: the repo
# cannot ship them, because .env.example is what a self-hoster copies and they
# would inherit the upstream author as their data controller. So they arrive as
# GitHub org variables and get written here, idempotently, before config:cache.
upsert_env() {
  local key="$1" value="$2"
  [ -z "$value" ] && return 0
  if grep -q "^${key}=" .env; then
    # Rewrite in place without a temp file the web server could serve.
    sed -i.bak "s|^${key}=.*|${key}=\"${value}\"|" .env && rm -f .env.bak
  else
    printf '\n%s="%s"\n' "$key" "$value" >> .env
  fi
}
upsert_env NEXO_LEGAL_OPERATOR "${NEXO_LEGAL_OPERATOR:-}"
upsert_env NEXO_LEGAL_CONTACT "${NEXO_LEGAL_CONTACT:-}"

php artisan config:cache
php artisan route:cache
php artisan view:cache
# Flush the rendered-page cache: it bakes in content-hashed @vite asset URLs, and
# a fresh public/build changes those hashes — stale entries would 404 the CSS.
php artisan cache:clear

php artisan up

# Tripwire: the code left on the server must be the commit deploy.yml built (or a
# newer one, when the server was already ahead). Anything else means the build in
# public/build and the code do not match, so the deploy fails loudly.
if [ -n "${DEPLOY_SHA:-}" ] && ! git merge-base --is-ancestor "$DEPLOY_SHA" HEAD; then
  echo "✗ HEAD is $(git rev-parse --short HEAD), not $DEPLOY_SHA nor a descendant of it: the build and the code do not match."
  exit 1
fi

echo "✓ Deployed $(git rev-parse --short HEAD)"
