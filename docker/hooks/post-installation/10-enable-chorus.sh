#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Runs once, after Nextcloud installs: enables Chorus and installs the Calendar, Contacts, Notes,
# Deck, Talk, News, Whiteboard, Collectives and Tables apps, which the bundled providers need (their tools
# are listed only for users with the app enabled). Collectives needs Teams (circles), which ships
# with Nextcloud: install() enables a shipped app.
set -e
occ() { php /var/www/html/occ "$@"; }

# install <app>: installs and enables an app from the app store. The download comes from GitHub
# releases, which sometimes answer 500, so it tries four times before failing.
install() {
	for wait in 5 15 30 0; do
		if occ app:list --enabled --output=json | grep -q "\"$1\""; then
			echo "$1 installed."
			return 0
		fi
		occ app:install "$1" || occ app:enable "$1" || true
		occ app:list --enabled --output=json | grep -q "\"$1\"" && { echo "$1 installed."; return 0; }
		[ "$wait" -eq 0 ] || { echo "Retrying $1 in ${wait}s ..."; sleep "$wait"; }
	done
	echo "Could not install $1." >&2
	return 1
}

occ app:enable chorus
echo "Chorus enabled."
for app in calendar contacts notes deck spreed news whiteboard circles collectives tables; do
	install "$app"
done
