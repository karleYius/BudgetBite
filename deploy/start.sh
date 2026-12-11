#!/bin/sh
set -eu

port="${PORT:-8080}"
case "$port" in
    ''|*[!0-9]*) echo 'PORT must be numeric.' >&2; exit 1 ;;
esac
test "$port" -ge 1 && test "$port" -le 65535
printf 'Listen %s\n' "$port" > /etc/apache2/ports.conf

if [ "${APP_ENV:-}" = production ]; then
    test -n "${APP_KEY:-}" || { echo 'APP_KEY is required.' >&2; exit 1; }
    case "${APP_URL:-}" in
        https://*) ;;
        *) echo 'Set APP_URL to the public HTTPS origin.' >&2; exit 1 ;;
    esac
    if [ "${APP_DEBUG:-false}" != false ] || [ "${SESSION_SECURE_COOKIE:-true}" != true ]; then
        echo 'Production requires APP_DEBUG=false and SESSION_SECURE_COOKIE=true.' >&2
        exit 1
    fi
fi

exec apache2-foreground
