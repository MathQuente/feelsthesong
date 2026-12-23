#!/usr/bin/env bash
# The free plan of Render puts the service to sleep after 15 minutes without a request.
# A call to its own public address counts as one, and /up never reaches the database,
# so Neon still sleeps. A failed call is only tried again on the next round.
#
# The same clock runs what has to happen once a day: keeping the schedule from running out.
day=''

while sleep "${KEEP_AWAKE_SECONDS:-600}"; do
    curl --fail --silent --show-error --max-time 90 --output /dev/null "$RENDER_EXTERNAL_URL/up" || true

    today="$(date +%F)"

    if [[ "$today" != "$day" ]]; then
        day="$today"
        # Beside the loop: it can take minutes, and the pings must not wait for it.
        nice -n 19 php artisan app:top-up-schedule &
    fi
done
