<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

/**
 * An authorization request Chorus cannot redirect back from: the client or the redirect URI is not
 * known, so the user sees an error page (spec: oauth, "Authorization request").
 */
class AuthorizationPageError extends \RuntimeException {
}
