#!/usr/bin/env bash
# Runs what has to happen once a day: keeping the schedule from running out.
# It does not keep the service awake: the 750 free hours of Render are shared by the
# whole account, and another service already stays on all month.
# So the first run is right at boot, before the service can go back to sleep.
day=''

while true; do
    today="$(date +%F)"

    if [[ "$today" != "$day" ]]; then
        day="$today"
        # In the background: it can take minutes.
        nice -n 19 php artisan app:top-up-schedule &
    fi

    sleep 600
done
