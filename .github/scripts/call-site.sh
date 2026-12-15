#!/usr/bin/env bash
# Calls one Trusted Panama Stays endpoint from a GitHub runner.
# Usage: bash .github/scripts/call-site.sh <last-try: yes|no> <curl arguments...>
#
# Some GitHub runners get no answer at all from the Hostinger server, while
# other runners reach it fine a few seconds later. So:
#   - call worked                       -> ok=true
#   - no connection at all, not last try -> ok=false (the next job retries from a new runner)
#   - site answered with an error, or no connection on the last try -> job fails
# A retry only happens when the request never reached the site, so the
# endpoint can never run twice.
set -u
last="$1"; shift
rm -f /tmp/response.txt
connected=$(curl -sS --fail-with-body --connect-timeout 30 --max-time 120 \
  -o /tmp/response.txt -w '%{time_appconnect}' "$@")
code=$?
if [ -f /tmp/response.txt ]; then cat /tmp/response.txt; echo; fi
if [ "$code" -eq 0 ]; then
  echo "ok=true" >> "$GITHUB_OUTPUT"
  exit 0
fi
if [ "$connected" = "0.000000" ] && [ "$last" != "yes" ]; then
  echo "::warning::No connection to the site from this runner (curl exit $code). Trying again from a new runner."
  echo "ok=false" >> "$GITHUB_OUTPUT"
  exit 0
fi
echo "::error::Call failed (curl exit $code, connection time $connected s)"
exit 1
