#!/bin/bash
# Concession Menu Board: wait for the website before Chrome starts.
# Put this line in a Chrome start script, just above the chromium line:
#   /home/USER/scripts/wait-for-menu.sh https://yoursite/menu-board/football-menu/
# and give chromium the screen address itself (not menu-start.html).
#
# - First run on this Pi: waits as long as it takes (no offline copy yet).
# - After that: waits up to WAIT_SECONDS, then lets Chrome start anyway; the
#   screen runs from its saved offline copy.

URL="$1"
WAIT_SECONDS=60
[[ "$URL" =~ ^https?:// ]] || { echo "Usage: $0 https://yoursite/menu-board/your-screen/" >&2; exit 1; }

PROBE="$(echo "$URL" | sed -E 's#^(https?://[^/]+).*#\1#')/wp-json/cmb/v1/version"
SEEN="$HOME/.cache/menu-start-ok"
mkdir -p "$HOME/.cache"
START=$(date +%s)

until curl -fsS -m 5 -o /dev/null "$PROBE?t=$(date +%s)"; do
	if [ -f "$SEEN" ] && [ $(( $(date +%s) - START )) -ge $WAIT_SECONDS ]; then
		exit 0
	fi
	sleep 3
done
touch "$SEEN"
