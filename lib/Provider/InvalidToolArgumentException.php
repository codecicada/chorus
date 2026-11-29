<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Provider;

/**
 * Thrown by a provider when an argument is missing, has the wrong type or has a wrong value.
 *
 * Chorus returns the message to the client as a tool error, so write it for the model: name the
 * argument and say what is expected.
 */
class InvalidToolArgumentException extends \InvalidArgumentException {
}
