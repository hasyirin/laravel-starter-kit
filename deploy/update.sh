#!/usr/bin/env bash

# Braces + the trailing exit keep bash from re-reading this file after `git pull`
# overwrites it mid-run. Do not add anything below the closing brace.
{
    set -euo pipefail

    if [[ $EUID -eq 0 ]]; then
        echo 'Do not run this script as root. Run it as the deploy user.' >&2
        exit 1
    fi

    cd "$(dirname "${BASH_SOURCE[0]}")/.."

    source deploy/env.sh
    source deploy/maintenance.sh

    OWNER="$(id -un)"
    STAGE=before-down

    restore_permissions() {
        sudo chown -R "$OWNER":www-data .
        sudo chmod -R g+rX,g-w .
        sudo chmod -R 775 storage bootstrap/cache
        sudo find storage/ bootstrap/cache/ -type f -exec chmod 664 {} +
        if [[ -e .env ]]; then
            sudo chmod 640 .env
        fi
        if [[ -e auth.json ]]; then
            sudo chmod 600 auth.json
        fi
    }

    report_stop() {
        case $STAGE in
            before-down)
                echo 'The update stopped before php artisan down finished.' >&2
                if [[ -e storage/framework/down && -e storage/framework/update-in-progress ]]; then
                    echo 'The app is still in maintenance mode, and an earlier update did not finish.' >&2
                elif [[ -e storage/framework/down ]]; then
                    echo 'The app is in maintenance mode.' >&2
                fi
                report_update_marker
                echo 'Fix the error, then run deploy/update.sh again.' >&2
                ;;
            down)
                echo 'The update stopped. The app is still in maintenance mode.' >&2
                report_update_marker
                echo 'The update runs git reset --hard, which discards edits to tracked files on the server.' >&2
                echo 'Fix the error, then run deploy/update.sh again.' >&2
                echo 'To bring the app back up now, run php artisan up.' >&2
                echo 'Warning: the code can be partly updated: pulled, but not installed, built, or migrated.' >&2
                ;;
        esac
    }

    trap 'report_stop; restore_permissions' EXIT

    restore_permissions

    git fetch

    if ! UPSTREAM="$(git rev-parse --abbrev-ref --symbolic-full-name '@{upstream}')"; then
        echo 'The current branch has no upstream branch. Set one with git branch --set-upstream-to.' >&2
        exit 1
    fi

    if ! git merge-base --is-ancestor HEAD "$UPSTREAM"; then
        echo "$UPSTREAM is not a fast-forward from HEAD. Make the server branch match it by hand." >&2
        exit 1
    fi

    if ! APP_ENVIRONMENT="$(resolve_app_env)"; then
        exit 1
    fi

    begin_update_maintenance
    STAGE=down

    rm -f bootstrap/cache/*.php

    git reset --hard
    git pull --ff-only

    mapfile -t COMPOSER_DEV_FLAGS < <(composer_dev_flags "$APP_ENVIRONMENT")
    composer install --optimize-autoloader "${COMPOSER_DEV_FLAGS[@]}" --no-interaction

    bun install --frozen-lockfile
    bun run build
    PUPPETEER_CACHE_DIR="$PWD/.cache/puppeteer" bunx puppeteer browsers install chrome-headless-shell

    php artisan migrate --force

    php artisan db:seed --force --class=UpdateSeeder

    restore_permissions
    sudo -u www-data php artisan optimize
    sudo -u www-data php artisan horizon:terminate

    end_update_maintenance
    STAGE=up

    warn_debug "$APP_ENVIRONMENT"

    exit 0
}
