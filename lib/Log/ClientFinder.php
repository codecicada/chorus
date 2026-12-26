<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Log;

use OCA\Chorus\OAuth\IOAuthStore;
use OCA\Chorus\OAuth\Token;
use OCP\Authentication\Token\IProvider;
use OCP\ISession;
use Psr\Log\LoggerInterface;

/**
 * Names the client of the current request (spec: tool-call-log, "Client").
 */
class ClientFinder {
	/**
	 * Where Nextcloud keeps the app password it signed the request in with, for Basic and Bearer alike.
	 * A key of Nextcloud core's session (OC\User\Session), not public API; AuthSettingsController of
	 * the settings app reads it in the same way.
	 */
	public const APP_PASSWORD_KEY = 'app_password';

	public function __construct(
		private ISession $session,
		private IProvider $appPasswords,
		private IOAuthStore $oauth,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Never throws: a client whose name cannot be read is still logged, without it.
	 *
	 * @param ?Token $token the Chorus access token the request carried
	 */
	public function find(?Token $token): CallingClient {
		if ($token !== null) {
			return new CallingClient(CallingClient::OAUTH, $token->grantId, $this->nameOf($token));
		}
		// Read from the session, not from the request: Nextcloud may have signed the request in from the
		// session and never checked the password in the header.
		$appPassword = $this->session->get(self::APP_PASSWORD_KEY);
		if (!is_string($appPassword) || $appPassword === '') {
			return new CallingClient(CallingClient::LOGIN_PASSWORD);
		}
		try {
			$found = $this->appPasswords->getToken($appPassword);
			return new CallingClient(CallingClient::APP_PASSWORD, (string)$found->getId(), self::name($found->getName()));
		} catch (\Throwable $e) {
			// Without the exception itself, whose trace could carry the app password.
			$this->logger->warning('Cannot look up the app password of a tool call: {reason}', ['reason' => $e::class]);
			return new CallingClient(CallingClient::APP_PASSWORD);
		}
	}

	private function nameOf(Token $token): ?string {
		try {
			return self::name($this->oauth->findClient($token->clientId)?->name ?? '');
		} catch (\Throwable $e) {
			$this->logger->warning('Cannot look up the OAuth client of a tool call', ['exception' => $e]);
			return null;
		}
	}

	private static function name(string $name): ?string {
		$name = LoggedValues::text($name);
		return $name === '' ? null : $name;
	}
}
