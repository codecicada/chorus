<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Controller;

use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\Authentication\Exceptions\InvalidTokenException;
use OCP\Authentication\Token\IProvider;
use OCP\Authentication\Token\IToken;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUserSession;
use OCP\Session\Exceptions\SessionNotAvailableException;

/**
 * Tells a sign-in of the user from one a program made with a credential it holds, such as an app
 * password (spec: oauth, "Only the user approves a client" and "Only the user changes OAuth clients
 * and settings"; grants, "Only the user changes grants").
 *
 * It asks for proof of the user rather than for signs of a program, so a sign-in it does not know is
 * refused. It comes on top of PasswordConfirmationRequired, which Nextcloud skips for some sign-in
 * backends and for the addresses in allowed_no_password_confirmation_ranges.
 *
 * Both session keys are set by Nextcloud's core (OC\User\Session, OC\Authentication\Login) and are
 * not public API: no public API tells how a request was signed in.
 */
class UserSignInGuard {
	/** The app password, Basic or Bearer. Nextcloud's own AuthSettingsController checks it too. */
	private const APP_PASSWORD = 'app_password';
	/** When the user last gave the login password, in the login form, a dialog or as Basic. */
	private const PASSWORD_CONFIRMED = 'last-password-confirm';

	public function __construct(
		private IRequest $request,
		private ISession $session,
		private IUserSession $userSession,
		private IProvider $tokens,
	) {
	}

	/**
	 * Whether the user signed in: with the login password, or in a session Nextcloud opened for them
	 * after its login page or single sign-on.
	 */
	public function isUserSignIn(): bool {
		$user = $this->userSession->getUser();
		if ($user === null || $this->session->exists(self::APP_PASSWORD)) {
			return false;
		}
		// Only programs send Bearer. A sign-in app that accepts tokens of its own, such as user_oidc, opens
		// a login session for them, so nothing below would tell. Its cookie sent alone passes: known limit.
		if (preg_match('/^\s*Bearer\b/i', $this->request->getHeader('Authorization')) === 1) {
			return false;
		}
		try {
			// The session of a login has its own id as a token.
			$token = $this->tokens->getToken($this->session->getId());
			return $token->getType() === IToken::TEMPORARY_TOKEN && $token->getUID() === $user->getUID();
		} catch (InvalidTokenException|SessionNotAvailableException) {
			// Two sign-ins last for this request only and have no such token. Basic with the login password
			// proves the user. The key alone does not: a session can keep it from an earlier user.
			return !empty($this->request->server['PHP_AUTH_USER']) && $this->session->exists(self::PASSWORD_CONFIRMED);
		}
	}

	/**
	 * For the write APIs, before anything else: the answer is that of Nextcloud's missing confirmation.
	 *
	 * @throws OCSForbiddenException the user did not sign in themselves
	 */
	public function requireUserSignIn(): void {
		if (!$this->isUserSignIn()) {
			throw new OCSForbiddenException('Password confirmation is required');
		}
	}

	/**
	 * For the lists that only the user reads: an MCP client must not learn about the user's other clients.
	 *
	 * @throws OCSForbiddenException the user did not sign in themselves
	 */
	public function requireUserToRead(): void {
		if (!$this->isUserSignIn()) {
			throw new OCSForbiddenException('App passwords and access tokens cannot read this list');
		}
	}
}
