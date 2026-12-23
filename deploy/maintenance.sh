update_marker_state() {
    local marker=storage/framework/update-in-progress
    local state

    if [[ ! -e $marker ]]; then
        echo "$marker is missing. It records the state of the app before the update." >&2
        echo 'Check whether the app must be up or in maintenance mode, and set it with php artisan up or php artisan down.' >&2
        return 1
    fi

    state="$(< "$marker")" || return 1
    if [[ $state != up && $state != down ]]; then
        echo "$marker must hold up or down: the state of the app before the update that did not finish. It holds '$state'." >&2
        echo 'Write up if the app was up before that update, or down if it was in maintenance mode. Then run deploy/update.sh again.' >&2
        return 1
    fi

    printf '%s\n' "$state"
}

begin_update_maintenance() {
    local marker=storage/framework/update-in-progress
    local state=up

    if [[ -e $marker ]]; then
        update_marker_state > /dev/null || return 1
    else
        if [[ -e storage/framework/down ]]; then
            state=down
        fi
        printf '%s\n' "$state" > "$marker" || return 1
    fi

    if [[ ! -e storage/framework/down ]]; then
        php artisan down --render='errors::503' || return 1
    fi
}

end_update_maintenance() {
    local marker=storage/framework/update-in-progress
    local state

    state="$(update_marker_state)" || return 1

    if [[ $state == up ]]; then
        php artisan up || return 1
    else
        echo 'The app was in maintenance mode before the update, so it stays in maintenance mode.' >&2
        echo 'To bring the app up, run php artisan up.' >&2
    fi

    rm -f "$marker" || return 1
}

report_update_marker() {
    local state

    state="$(update_marker_state 2> /dev/null)" || return 0

    if [[ $state == up ]]; then
        echo 'Before this update, the app was up. The next run of deploy/update.sh brings it back up.' >&2
    else
        echo 'Before this update, the app was already in maintenance mode. The next run of deploy/update.sh keeps it in maintenance mode.' >&2
        echo 'If you run php artisan up now, the next run of deploy/update.sh puts the app back in maintenance mode and keeps it there.' >&2
    fi
}
