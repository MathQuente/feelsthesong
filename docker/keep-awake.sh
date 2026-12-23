#!/usr/bin/env bash
# The free plan of Render puts the service to sleep after 15 minutes without a request.
# A call to its own public address counts as one, and /up never reaches the database,
# so Neon still sleeps. A failed call is only tried again on the next round.
while sleep "${KEEP_AWAKE_SECONDS:-600}"; do
    curl --fail --silent --show-error --max-time 90 --output /dev/null "$RENDER_EXTERNAL_URL/up" || true
done
