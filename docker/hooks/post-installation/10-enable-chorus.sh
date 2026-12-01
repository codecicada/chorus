#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Runs once, after Nextcloud installs: enables Chorus and installs the Calendar app, which the
# bundled Calendar provider needs (its tools are listed only for users with Calendar enabled).
set -e
php /var/www/html/occ app:enable chorus
echo "Chorus enabled."
php /var/www/html/occ app:install calendar
echo "Calendar installed."
