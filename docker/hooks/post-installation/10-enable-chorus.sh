#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Runs once, after Nextcloud installs: enables Chorus and installs the Calendar, Contacts, Notes and Deck apps,
# which the bundled providers need (their tools are listed only for users with the app enabled).
set -e
php /var/www/html/occ app:enable chorus
echo "Chorus enabled."
php /var/www/html/occ app:install calendar
echo "Calendar installed."
php /var/www/html/occ app:install contacts
echo "Contacts installed."
php /var/www/html/occ app:install notes
echo "Notes installed."
php /var/www/html/occ app:install deck
echo "Deck installed."
