<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Mcp;

use OCA\Chorus\AppInfo\Application;
use OCA\Chorus\OAuth\OAuthConfig;
use OCA\Chorus\OAuth\OAuthUrls;
use OCA\Chorus\OAuth\TokenService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Signs the user in at the MCP endpoint (spec: mcp-endpoint, "Signed-in users only").
 *
 * The endpoint is a public page, so it does this itself: a user Nextcloud already signed in (app
 * password or browser session) passes; with OAuth on, a Chorus access token signs its user in for
 * this request only. Every other request gets the 401 or login redirect Nextcloud's own sign-in
 * gives, plus an OAuth challenge while OAuth is on.
 *
 * A token sign-in also puts the user id into this request's session, as Nextcloud's own token
 * login does: some apps' services (Deck's) take their user from the session's user_id when they
 * are built, and would otherwise run without a user. end() removes it after the request, and a
 * session that carries a user id without a matching login token is refused by Nextcloud anyway,
 * so the token stays usable at the MCP endpoint only.
 *
 * A refused token is not throttled: tokens have about 285 bits, so guessing is hopeless, and
 * Nextcloud's brute-force delay would slow every request from the address, including clients that
 * merely hold an expired token and the app-password clients behind the same address.
 */
class SignIn {
	/** Whether this sign-in put the user id into the session, so end() takes it out again. */
	private bool $sessionUserSet = false;

	public function __construct(
		private IUserSession $userSession,
		private IUserManager $userManager,
		private IAppManager $appManager,
		private OAuthConfig $config,
		private TokenService $tokens,
		private OAuthUrls $urls,
		private ISession $session,
	) {
	}

	/**
	 * @return IUser|Response the signed-in user, or the response that refuses the request
	 */
	public function signIn(IRequest $request): IUser|Response {
		$user = $this->userSession->getUser();
		$badToken = false;
		if ($user === null) {
			$authorization = $request->getHeader('Authorization');
			if (str_starts_with($authorization, 'Bearer ')) {
				$user = $this->config->isEnabled() ? $this->userOfToken(trim(substr($authorization, 7))) : null;
				if ($user === null) {
					$badToken = true;
				} else {
					$this->userSession->setVolatileActiveUser($user);
					$this->session->set('user_id', $user->getUID());
					$this->sessionUserSet = true;
				}
			}
		}

		if ($user === null) {
			return $this->refuse($request, $badToken);
		}
		// The endpoint is a public page, so Nextcloud no longer checks this before the controller runs.
		if (!$this->appManager->isEnabledForUser(Application::APP_ID, $user)) {
			return new JSONResponse(['message' => 'App is not enabled'], Http::STATUS_PRECONDITION_FAILED);
		}
		return $user;
	}

	/**
	 * Ends a token sign-in: the user id leaves the session, so nothing after this request sees it.
	 */
	public function end(): void {
		if ($this->sessionUserSet) {
			$this->session->remove('user_id');
			$this->sessionUserSet = false;
		}
	}

	private function userOfToken(string $token): ?IUser {
		$uid = $this->tokens->userIdForAccessToken($token);
		$user = $uid === null ? null : $this->userManager->get($uid);
		return $user !== null && $user->isEnabled() ? $user : null;
	}

	private function refuse(IRequest $request, bool $badToken): Response {
		if (stripos($request->getHeader('Accept'), 'html') !== false) {
			return new RedirectResponse($this->urls->login($request->getRequestUri()));
		}
		$response = new JSONResponse(['message' => 'Current user is not logged in'], Http::STATUS_UNAUTHORIZED);
		if ($this->config->isEnabled()) {
			$challenge = 'Bearer resource_metadata="' . $this->urls->resourceMetadata() . '"';
			$response->addHeader('WWW-Authenticate', $badToken ? $challenge . ', error="invalid_token"' : $challenge);
		}
		return $response;
	}
}
