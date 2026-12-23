#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Installs a built package (scripts/package.sh) into a fresh Nextcloud and runs the smoke test,
# the way an operator installs Chorus: unpacked into custom_apps/chorus, owned by www-data,
# directories 750 and files 640, then enabled with occ.
# Example: ./scripts/smoke-package.sh build/chorus-0.1.0.tar.gz
# Settings: NC_VERSION, NC_PORT (see docker-compose.package.yml). Clean up afterwards with
#   docker compose -f docker-compose.package.yml down -v
set -eu
cd "$(dirname "$0")/.."

fail() { echo "FAIL: $*" >&2; exit 1; }

[ $# -eq 1 ] || { echo "usage: $0 <package.tar.gz>" >&2; exit 2; }
package="$1"
[ -f "$package" ] || fail "no such package: $package"

compose() { docker compose -f docker-compose.package.yml "$@"; }
occ() { compose exec -T -u www-data nextcloud php /var/www/html/occ "$@"; }
APPS=/var/www/html/custom_apps

echo "Starting Nextcloud ${NC_VERSION:-35} without Chorus ..."
compose up -d --wait --wait-timeout 600

if occ app:list --output=json | grep -q '"chorus"'; then
	fail "Chorus is already present in this Nextcloud; run 'docker compose -f docker-compose.package.yml down -v' first"
fi

echo "Installing $package into $APPS/chorus ..."
compose exec -T -u www-data nextcloud tar -xzf - -C "$APPS" <"$package"
# shellcheck disable=SC2016 # $1 expands inside the container.
compose exec -T -u www-data nextcloud sh -c '
	set -e
	[ -f "$1/chorus/appinfo/info.xml" ] || { echo "the package has no chorus/appinfo/info.xml" >&2; exit 1; }
	find "$1/chorus" -type d -exec chmod 750 {} +
	find "$1/chorus" -type f -exec chmod 640 {} +
' sh "$APPS"

occ app:enable chorus
# The bundled Calendar, Contacts, Notes, Deck, Talk, News, Whiteboard, Collectives and Tables providers
# need those apps, from the app store. Collectives needs Teams (circles), which ships with Nextcloud and is
# enabled rather than installed. The download comes from GitHub releases, which sometimes answer
# 500, so each install is tried four times.
for app in calendar contacts notes deck spreed news whiteboard circles collectives tables; do
	for wait in 5 15 30 0; do
		{ occ app:install "$app" || occ app:enable "$app"; } && break
		[ "$wait" -ne 0 ] || fail "could not install $app"
		echo "Retrying $app in ${wait}s ..."
		sleep "$wait"
	done
done

NC_URL="http://localhost:${NC_PORT:-8080}" \
	SMOKE_OCC="docker compose -f docker-compose.package.yml exec -T -u www-data nextcloud php /var/www/html/occ" \
	./scripts/smoke.sh
