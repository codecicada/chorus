<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Mcp;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\OAuth\Token;

/**
 * The client behind the current MCP request, as far as Chorus knows it (spec: grants, "Client caps
 * narrow grants"; tool-call-log, "Client"). SignIn fills it and clears it after the request;
 * GrantResolver and ToolCallLog read it.
 *
 * Nextcloud's container hands out one instance per request. Always take it from there: a second
 * instance would know no cap, and so lift it.
 */
class Caller {
	/** The most the client may do; null when it has no cap, as with an app password. */
	private ?Level $cap = null;
	/** The Chorus access token of the request; null for every other sign-in. */
	private ?Token $token = null;

	public function signedIn(?Level $cap, ?Token $token = null): void {
		$this->cap = $cap;
		$this->token = $token;
	}

	public function clear(): void {
		$this->cap = null;
		$this->token = null;
	}

	public function token(): ?Token {
		return $this->token;
	}

	/**
	 * The lower of the user's level and the client's cap.
	 */
	public function narrow(Level $level): Level {
		return $this->cap === null || $this->cap->allows($level) ? $level : $this->cap;
	}
}
