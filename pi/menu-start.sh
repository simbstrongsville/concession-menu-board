#!/bin/bash
# Concession Menu Board: Pi start script (replaces menu-start.html).
#
# Waits until the website answers, then opens Chrome straight at the screen
# address. Opening the screen directly (instead of a file:// page that then
# jumps to the website) avoids the black screen some Pis show after that jump.
#
# Usage, in the autostart file:
#   /home/pi/menu-start.sh https://yoursite/menu-board/football-menu/ &
#
# - First run on this Pi: waits as long as it takes (no offline copy yet).
# - After that: waits up to WAIT_SECONDS, then opens the screen anyway, which
#   runs from its saved offline copy.

URL="$1"
WAIT_SECONDS=60

if [[ ! "$URL" =~ ^https?:// ]]; then
	echo "Usage: $0 https://yoursite/menu-board/your-screen/" >&2
	exit 1
fi

ORIGIN=$(echo "$URL" | sed -E 's#^(https?://[^/]+).*#\1#')
PROBE="$ORIGIN/wp-json/cmb/v1/version"
SEEN="$HOME/.cache/menu-start-ok"
mkdir -p "$HOME/.cache"
START=$(date +%s)

until curl -fsS -m 5 -o /dev/null "$PROBE?t=$(date +%s)"; do
	if [ -f "$SEEN" ] && [ $(( $(date +%s) - START )) -ge $WAIT_SECONDS ]; then
		break
	fi
	sleep 3
done
curl -fsS -m 5 -o /dev/null "$PROBE?t=$(date +%s)" && touch "$SEEN"

BROWSER=$(command -v chromium || command -v chromium-browser)
exec "$BROWSER" --kiosk --noerrdialogs --disable-infobars --no-first-run \
	--disable-session-crashed-bubble --hide-crash-restore-bubble \
	--password-store=basic --autoplay-policy=no-user-gesture-required \
	"$URL"
