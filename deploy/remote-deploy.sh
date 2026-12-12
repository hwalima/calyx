#!/usr/bin/env bash
# Runs ON THE SERVER (cPanel) over SSH, invoked by deploy/deploy.ps1 right
# after it has fast-forwarded the checkout to the new commit. (The pull is done
# by deploy.ps1 first, so this script is never overwritten while it runs.)
#
# Usage: bash deploy/remote-deploy.sh <previous_commit> <php_bin> <migrate:0|1> <composer:0|1>
set -euo pipefail

BEFORE="${1:?previous commit required}"
PHP="${2:-php}"
MIGRATE="${3:-0}"
COMPOSER_RUN="${4:-1}"

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
cd "$APP_DIR"
AFTER="$(git rev-parse HEAD)"

step() { printf '\n==> %s\n' "$*"; }

step "Deploying in $APP_DIR"
echo "  ${BEFORE:0:7} -> ${AFTER:0:7}"
"$PHP" -v | head -1

if [ "$COMPOSER_RUN" = "1" ]; then
    COMPOSER_BIN="$(command -v composer || true)"
    if [ -z "$COMPOSER_BIN" ] && [ -x /opt/cpanel/composer/bin/composer ]; then
        COMPOSER_BIN=/opt/cpanel/composer/bin/composer
    fi
    if [ ! -d vendor ] || ! git diff --quiet "$BEFORE" "$AFTER" -- composer.json composer.lock; then
        if [ -n "$COMPOSER_BIN" ]; then
            step "Composer install (dependencies changed)"
            "$PHP" "$COMPOSER_BIN" install --no-dev --no-interaction --prefer-dist --optimize-autoloader
        else
            echo "  !! Dependencies changed but composer was not found on the server."
            exit 1
        fi
    else
        step "Composer: no dependency changes, skipping"
    fi
fi

if [ "$MIGRATE" = "1" ]; then
    step "Running migrations (maintenance mode on)"
    "$PHP" artisan down --retry=15 || true
    trap '"$PHP" artisan up || true' EXIT
    "$PHP" artisan migrate --force
fi

step "Clearing caches"
# Routes and config are loaded conditionally from DB state (addons, settings),
# so caches are cleared rather than rebuilt.
"$PHP" artisan optimize:clear

if [ ! -e public/storage ]; then
    step "Linking storage"
    "$PHP" artisan storage:link || true
fi

step "Done: $(git log -1 --pretty='%h %s')"
