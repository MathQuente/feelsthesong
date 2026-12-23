#!/usr/bin/env bash
# Runs the web server, PHP and Reverb in one container. If any of them stops, the
# container stops too, so the host restarts it.
set -euo pipefail

export PORT="${PORT:-10000}"
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost:$PORT}}"

sed "s/__PORT__/$PORT/" docker/nginx.conf > /tmp/nginx.conf

# The free plan of Render has no shell or release step, so both happen here.
php artisan migrate --force
php artisan config:cache
# Livewire derives its asset address from APP_KEY, which the build does not have.
php artisan route:cache

pids=()
awake=()
trap 'kill "${pids[@]}" "${awake[@]}" 2>/dev/null; wait; exit 0' TERM INT

php artisan reverb:start --host=127.0.0.1 --port="${REVERB_SERVER_PORT:-8081}" &
pids+=($!)
php-fpm --nodaemonize &
pids+=($!)
nginx -c /tmp/nginx.conf -g 'daemon off;' &
pids+=($!)

# Not among the server processes: the site goes on without it.
if [[ -n "${RENDER_EXTERNAL_URL:-}" ]]; then
    bash docker/keep-awake.sh &
    awake+=($!)
fi

wait -n "${pids[@]}" || true
echo 'A server process stopped; shutting down.' >&2
kill "${pids[@]}" "${awake[@]}" 2>/dev/null || true
exit 1
