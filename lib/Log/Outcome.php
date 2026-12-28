<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Log;

/**
 * How a tool call ended (spec: tool-call-log, "Outcomes"). The log keeps this word and never the
 * result or error text, because both can hold content.
 */
enum Outcome: string {
	/** The provider was called and has not returned. It stays so when PHP stops during the call. */
	case Started = 'started';
	/** The tool returned a result. */
	case Ok = 'ok';
	/** The tool returned an error result. */
	case Error = 'error';
	/** The arguments broke the input schema, or the provider refused them. */
	case Invalid = 'invalid';
	/** The tool exists, but the user's grant or the client's cap does not reach it. */
	case Refused = 'refused';
	/** The user has no app that publishes a tool with this name. */
	case Unknown = 'unknown';
	/** The call ended with an exception. */
	case Failed = 'failed';
}
