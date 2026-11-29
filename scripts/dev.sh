#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Runs a command in a PHP 8.2 container with Composer, so contributors need no local PHP.
# Example: ./scripts/dev.sh composer test:unit
set -e
cd "$(dirname "$0")/.."
exec docker run --rm -it \
	--user "$(id -u):$(id -g)" \
	-e COMPOSER_HOME=/tmp/composer \
	-v "$PWD":/app -w /app \
	composer:2 sh -c 'exec "$@"' sh "$@"
