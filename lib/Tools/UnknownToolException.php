<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tools;

/**
 * The client called a tool name that this user does not have.
 */
class UnknownToolException extends \RuntimeException {
}
