#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Shows where PHP crashed in the throwaway Nextcloud: the stack, the registers and the loaded libraries
# of every core dump Apache left in /tmp (docker/apache/crash.conf). Without a crash it says so. An
# address in no library is code that PHP's JIT compiled. Such a crash is a bug in PHP or in one of
# its extensions, whatever PHP code set it off.
# The kernel must write plain core files: CI sets kernel.core_pattern=core.
# Example: ./scripts/crash-report.sh, or for the package setup
#   ./scripts/crash-report.sh -f docker-compose.package.yml
set -eu
cd "$(dirname "$0")/.."

compose() { docker compose "$@"; }
[ -n "$(compose "$@" ps -q nextcloud)" ] || { echo "Nextcloud is not running, so there is nothing to check."; exit 0; }
crashes=$(compose "$@" logs nextcloud 2>/dev/null | grep 'exit signal' || true)
# shellcheck disable=SC2016 # $f expands inside the container.
cores=$(compose "$@" exec -T nextcloud sh -c 'for f in /tmp/core*; do [ ! -f "$f" ] || echo "$f"; done' </dev/null)
if [ -z "$crashes$cores" ]; then
	echo "No PHP crash."
	exit 0
fi

[ -z "${GITHUB_ACTIONS:-}" ] || echo "::warning title=PHP crashed::PHP crashed during the smoke test. The step \"Report PHP crashes\" shows where."
echo "Apache's log:"
echo "$crashes"
if [ -z "$cores" ]; then
	echo "There is no core dump, so the place is unknown."
	exit 0
fi
compose "$@" exec -T nextcloud sh -c 'apt-get update -qq && apt-get install -y -qq --no-install-recommends gdb' </dev/null >/dev/null 2>&1 \
	|| { echo "Could not install gdb, so the place is unknown."; exit 0; }
for core in $cores; do
	echo "== $core"
	# shellcheck disable=SC2016 # $pc is gdb's.
	compose "$@" exec -T nextcloud gdb -batch -nx \
		-iex 'set auto-load no' -ex 'bt 60' -ex 'info registers' -ex 'x/12i $pc' -ex 'info sharedlibrary' \
		/usr/sbin/apache2 "$core" </dev/null 2>&1 | grep -v '^\[New LWP\|^warning: ' || true
done
