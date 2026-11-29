#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Runs once, after Nextcloud installs: enables Chorus.
set -e
php /var/www/html/occ app:enable chorus
echo "Chorus enabled."
