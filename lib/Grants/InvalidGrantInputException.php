<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Grants;

/**
 * An admin's grant input was refused. The message is shown to the admin as is.
 */
class InvalidGrantInputException extends \RuntimeException {
}
