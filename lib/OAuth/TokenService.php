<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

use OCA\Chorus\Grants\Level;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;

/**
 * Codes and tokens (spec: oauth, "Consent", "Token request", "Refresh", "Bearer token at the endpoint",
 * "Tokens only for enabled users", "Cap on a client").
 *
 * Codes and tokens are random strings stored only as SHA-256 hashes. They are Chorus's own: no
 * Nextcloud token is created, so they work at the MCP endpoint only.
 */
class TokenService {
	public const SCOPE = 'mcp';
	public const CODE_TTL = 600;
	public const ACCESS_TTL = 3600;
	public const REFRESH_TTL = 30 * 86400;

	private const TOKEN_LENGTH = 48;

	public function __construct(
		private IOAuthStore $store,
		private ITimeFactory $time,
		private ISecureRandom $random,
		private IUserManager $users,
	) {
	}

	/**
	 * @param Level|null $maxLevel the most the client may do; null is no cap
	 */
	public function issueCode(string $clientId, string $userId, string $redirectUri, string $codeChallenge, ?Level $maxLevel): string {
		$code = $this->secret();
		$this->store->addCode(new Code(self::hash($code), $clientId, $userId, $redirectUri, $codeChallenge, $this->time->getTime() + self::CODE_TTL, $maxLevel));
		return $code;
	}

	/**
	 * @throws OAuthError invalid_grant
	 */
	public function exchangeCode(string $code, string $clientId, string $redirectUri, string $verifier): TokenPair {
		$stored = $code === '' ? null : $this->store->takeCode(self::hash($code));
		if ($stored === null
			|| $stored->expiresAt < $this->time->getTime()
			|| !hash_equals($stored->clientId, $clientId)
			|| !hash_equals($stored->redirectUri, $redirectUri)
			|| !hash_equals($stored->codeChallenge, self::challengeOf($verifier))) {
			throw new OAuthError('invalid_grant', 'The code is invalid, expired or already used, or does not match');
		}
		if (!$this->isActiveUser($stored->userId)) {
			throw new OAuthError('invalid_grant', 'The user is disabled or no longer exists');
		}
		return $this->issueTokens($this->random->generate(32, ISecureRandom::CHAR_ALPHANUMERIC), $stored->clientId, $stored->userId, $stored->maxLevel);
	}

	/**
	 * @throws OAuthError invalid_grant
	 */
	public function refresh(string $refreshToken, string $clientId): TokenPair {
		$hash = self::hash($refreshToken);
		$stored = $refreshToken === '' ? null : $this->store->findToken($hash);
		if ($stored === null || $stored->kind !== Token::REFRESH || !hash_equals($stored->clientId, $clientId)) {
			throw new OAuthError('invalid_grant', 'The refresh token is invalid');
		}
		if ($stored->expiresAt < $this->time->getTime()) {
			throw new OAuthError('invalid_grant', 'The refresh token has expired');
		}
		$user = $this->users->get($stored->userId);
		if ($user === null || !$user->isEnabled()) {
			// Normally the listeners already deleted a disabled user's tokens; end the grant if they
			// could not. A missing user may be a user backend that is briefly unreachable, so the grant
			// stays: deleting the user deletes it.
			if ($user !== null) {
				$this->store->deleteGrant($stored->grantId);
			}
			throw new OAuthError('invalid_grant', 'The user is disabled or no longer exists');
		}
		if ($stored->used || !$this->store->markUsed($hash)) {
			// A refresh token used twice was stolen or replayed: end the whole grant (OAuth 2.1, 4.3.1).
			$this->store->deleteGrant($stored->grantId);
			throw new OAuthError('invalid_grant', 'The refresh token was already used');
		}
		$maxLevel = $stored->maxLevel;
		$pair = $this->issueTokens($stored->grantId, $stored->clientId, $stored->userId, $maxLevel);
		// The user may revoke the grant or change its level while this request runs. Both reach the
		// used token, but perhaps not the new ones, so read it again until the levels agree.
		while (true) {
			$used = $this->store->findToken($hash);
			if ($used === null) {
				// The grant was revoked while this request ran: do not bring it back.
				$this->store->deleteGrant($stored->grantId);
				throw new OAuthError('invalid_grant', 'The refresh token was revoked');
			}
			if ($used->maxLevel === $maxLevel) {
				return $pair;
			}
			$maxLevel = $used->maxLevel;
			$this->store->setTokenLevel(self::hash($pair->accessToken), $maxLevel);
			$this->store->setTokenLevel(self::hash($pair->refreshToken), $maxLevel);
		}
	}

	/**
	 * @return Token|null the stored access token, if it is valid and unexpired
	 */
	public function accessToken(string $accessToken): ?Token {
		if ($accessToken === '') {
			return null;
		}
		$stored = $this->store->findToken(self::hash($accessToken));
		if ($stored === null || $stored->kind !== Token::ACCESS || $stored->expiresAt < $this->time->getTime()) {
			return null;
		}
		return $stored;
	}

	/**
	 * @return int the number of codes and tokens deleted
	 */
	public function revokeUser(string $userId): int {
		return $this->store->deleteUser($userId);
	}

	/**
	 * Whether a Bearer value has the form of Chorus's own tokens. App passwords and the tokens of
	 * Nextcloud's oauth2 app are longer or carry dashes.
	 */
	public static function looksIssued(string $token): bool {
		return preg_match('/^[A-Za-z0-9]{' . self::TOKEN_LENGTH . '}$/D', $token) === 1;
	}

	private function isActiveUser(string $userId): bool {
		$user = $this->users->get($userId);
		return $user !== null && $user->isEnabled();
	}

	private function issueTokens(string $grantId, string $clientId, string $userId, ?Level $maxLevel): TokenPair {
		$now = $this->time->getTime();
		$access = $this->secret();
		$refresh = $this->secret();
		$this->store->addToken(new Token(self::hash($access), Token::ACCESS, $grantId, $clientId, $userId, $now + self::ACCESS_TTL, maxLevel: $maxLevel));
		$this->store->addToken(new Token(self::hash($refresh), Token::REFRESH, $grantId, $clientId, $userId, $now + self::REFRESH_TTL, maxLevel: $maxLevel));
		return new TokenPair($access, $refresh, self::ACCESS_TTL);
	}

	private function secret(): string {
		return $this->random->generate(self::TOKEN_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC);
	}

	private static function hash(string $secret): string {
		return hash('sha256', $secret);
	}

	/**
	 * The S256 code challenge of a verifier (RFC 7636 4.2); '' for a malformed verifier, which matches no challenge.
	 */
	private static function challengeOf(string $verifier): string {
		if (preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) !== 1) {
			return '';
		}
		return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
	}
}
