env_trim() {
    local value=$1
    value="${value#"${value%%[![:space:]]*}"}"
    value="${value%"${value##*[![:space:]]}"}"
    printf '%s' "$value"
}

env_value() {
    local key=$1
    local file=${2:-.env}
    local -a lines
    mapfile -t lines < <(grep -E "^[[:space:]]*(export[[:space:]]+)?${key}[[:space:]]*=" "$file" 2>/dev/null)

    if (( ${#lines[@]} == 0 )); then
        return 1
    fi

    local value=${lines[-1]#*=}
    value=${value%$'\r'}
    value="$(env_trim "$value")"
    local quote=${value:0:1}
    local rest=${value:1}
    if [[ ( $quote == '"' || $quote == "'" ) && $rest == *"$quote"* ]]; then
        local after
        after="$(env_trim "${rest#*"$quote"}")"
        if [[ -z $after || $after == '#'* ]]; then
            value=${rest%%"$quote"*}
        fi
    else
        value="$(env_trim "${value%%#*}")"
    fi
    printf '%s\n' "$value"

    if (( ${#lines[@]} > 1 )); then
        return 2
    fi
}

resolve_app_env() {
    local file=${1:-.env}
    local value
    local status=0
    value="$(env_value APP_ENV "$file")" || status=$?

    if (( status == 1 )); then
        echo "$file has no APP_ENV line. Add APP_ENV=production on the live server, or another name such as APP_ENV=staging on a test server. Then run the script again." >&2
        return 1
    fi
    if (( status != 0 )); then
        echo "$file has more than one APP_ENV line. Keep one APP_ENV line, then run the script again." >&2
        return 1
    fi
    if [[ -z $value ]]; then
        echo "APP_ENV is empty in $file. Set APP_ENV=production on the live server, or another name such as APP_ENV=staging on a test server. Then run the script again." >&2
        return 1
    fi
    if [[ ! $value =~ ^[A-Za-z0-9_.-]+$ ]]; then
        echo "Cannot read APP_ENV in $file. Use only letters, digits, dots, dashes and underscores, then run the script again." >&2
        return 1
    fi
    if [[ $value != production && ${value,,} == production ]]; then
        echo "APP_ENV is $value in $file. Laravel reads only the exact value production. Write production in lower case, then run the script again." >&2
        return 1
    fi
    if [[ -n ${APP_ENV+set} && -z $APP_ENV ]]; then
        echo "The shell exports an empty APP_ENV, but $file sets APP_ENV=$value. Laravel uses the empty shell value." >&2
        echo "Run unset APP_ENV, or set the same value in both places. Then run the script again." >&2
        return 1
    fi
    if [[ -n ${APP_ENV+set} && $APP_ENV != "$value" ]]; then
        echo "The shell exports APP_ENV=$APP_ENV, but $file sets APP_ENV=$value. Laravel uses the shell value." >&2
        echo "Run unset APP_ENV, or set the same value in both places. Then run the script again." >&2
        return 1
    fi

    printf '%s\n' "$value"
}

composer_dev_flags() {
    if [[ $1 == production ]]; then
        echo '--no-dev'
    fi
}

env_truthy() {
    case ${1,,} in
        '' | false | '(false)' | 0 | null | '(null)' | empty | '(empty)')
            return 1
            ;;
    esac
}

debug_on() {
    local value
    local status=0
    value="$(env_value APP_DEBUG "${1:-.env}")" || status=$?

    if (( status == 1 )); then
        return 1
    fi

    env_truthy "$value"
}

debugbar_visible() {
    local file=${1:-.env}
    local value
    local status=0

    if ! debug_on "$file"; then
        return 1
    fi

    value="$(env_value DEBUGBAR_ENABLED "$file")" || status=$?
    if (( status == 1 )); then
        return 0
    fi
    if [[ ${value,,} == null || ${value,,} == '(null)' ]]; then
        return 0
    fi

    env_truthy "$value"
}

warn_debug() {
    local environment=$1
    local file=${2:-.env}

    if [[ $environment == production ]] || ! debug_on "$file"; then
        return 0
    fi

    echo >&2
    echo "WARNING: APP_DEBUG is on, so error pages show stack traces and request data to every visitor." >&2
    if [[ $environment != testing ]] && debugbar_visible "$file"; then
        echo 'Debugbar shows queries and session data to every visitor.' >&2
        echo 'Set DEBUGBAR_ENABLED=false to keep debug error pages without Debugbar.' >&2
    fi
    echo "Turn debug off when you are done: set APP_DEBUG=false in $file." >&2
}
