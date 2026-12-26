<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\AppClients;

use OCA\Chorus\Grants\Level;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Authentication\Exceptions\ExpiredTokenException;
use OCP\Authentication\Exceptions\InvalidTokenException;
use OCP\Authentication\Exceptions\WipeTokenException;
use OCP\Authentication\Token\IProvider;
use OCP\Authentication\Token\IToken;

/**
 * Recognises the app passwords behind a request and keeps a row for each, with the limit its user
 * set (spec: app-clients). Nextcloud has no public API to list a user's app passwords, so a client
 * is known from its first request on.
 */
class AppClients {
	private const REFRESH_AFTER = 3600;
	private const NAME_LENGTH = 200;

	public function __construct(
		private IProvider $provider,
		private IAppClientStore $store,
		private ITimeFactory $time,
	) {
	}

	/**
	 * The app passwords a request came with, each once.
	 *
	 * @param ?string $ofSession the secret Nextcloud's session holds for an app-password sign-in
	 * @param list<string> $sent what the request itself carries: an app password, a login password
	 *                           or a token of something else
	 * @return array<int, IToken> by token id
	 * @throws InvalidTokenException the session's app password has ended since Nextcloud read it, or
	 *                               one that was sent has expired or is marked for remote wipe
	 */
	public function tokens(?string $ofSession, array $sent): array {
		$tokens = [];
		if ($ofSession !== null) {
			$token = $this->provider->getToken($ofSession);
			$tokens[$token->getId()] = $token;
		}
		foreach ($sent as $secret) {
			try {
				$token = $this->provider->getToken($secret);
			} catch (ExpiredTokenException|WipeTokenException $e) {
				throw $e;
			} catch (InvalidTokenException) {
				continue;
			}
			if ($token->getType() === IToken::PERMANENT_TOKEN) {
				$tokens[$token->getId()] = $token;
			}
		}
		return $tokens;
	}

	/**
	 * The most the client with this app password may do, null for no limit. Adds the client when it
	 * is new and notes its name and last use, at most hourly.
	 */
	public function limit(IToken $token): ?Level {
		$now = $this->time->getTime();
		$name = mb_substr($token->getName(), 0, self::NAME_LENGTH);
		$client = $this->store->find($token->getId());
		if ($client === null) {
			$this->store->add(new AppClient($token->getId(), $token->getUID(), $name, $now, null));
			// Read it again: another request may have been first, and the user may have set a limit since.
			$client = $this->store->find($token->getId())
				?? throw new \RuntimeException('The app password was removed during the request');
		}
		if ($now - $client->lastUsed >= self::REFRESH_AFTER) {
			$this->store->refresh($client->tokenId, $name, $now);
		}
		return $client->maxLevel;
	}
}
