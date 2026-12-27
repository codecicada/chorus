<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Mcp;

use OCA\Chorus\AppClients\AppClients;
use OCA\Chorus\AppInfo\Application;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\OAuth\OAuthConfig;
use OCA\Chorus\OAuth\OAuthUrls;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\OAuth\TokenService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\Authentication\Exceptions\InvalidTokenException;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Signs the user in at the MCP endpoint (spec: mcp-endpoint, "Signed-in users only").
 *
 * The endpoint is a public page, so it does this itself: a user Nextcloud signed in with HTTP Basic
 * (an app password) passes; with OAuth on, a Chorus access token signs its user in for this request
 * only. Every other request gets the 401 or login redirect Nextcloud's own sign-in gives, plus an
 * OAuth challenge while OAuth is on.
 *
 * A browser session alone is refused. The page has no CSRF check, and a browser sends its session
 * cookie with any request, a cross-site one included. It adds an Authorization header cross-site
 * only from a script, which needs a CORS preflight Chorus never answers. So a request must carry a
 * Basic or Bearer header of its own, whoever Nextcloud signed in.
 *
 * A token sign-in also puts the user id into this request's session, as Nextcloud's own token
 * login does: some apps' services (Deck's) take their user from the session's user_id when they
 * are built, and would otherwise run without a user. end() removes it after the request, and a
 * session that carries a user id without a matching login token is refused by Nextcloud anyway,
 * so the token stays usable at the MCP endpoint only.
 *
 * A token may carry a cap, the most its client may do. It goes to Caller, which narrows the user's
 * grants with it until end() (spec: oauth, "Cap on a client"). When the request carries a browser
 * session next to the token, Nextcloud signs the user in from the session. The cap holds then too,
 * and a token that has ended or is another user's is refused: the session must not give a client
 * more than its token does.
 *
 * An app password may have a limit too (spec: app-clients, "Limit on an app password"). Nextcloud
 * keeps the one it signed the user in with in the session, but a browser session sent along wins
 * over the header, so both are looked up. The lowest limit of everything the request carries
 * counts. Nextcloud passes a Basic password on as PHP_AUTH_PW, whatever the case of the scheme.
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
		private Caller $caller,
		private AppClients $appClients,
	) {
	}

	/**
	 * @return IUser|Response the signed-in user, or the response that refuses the request
	 */
	public function signIn(IRequest $request): IUser|Response {
		$this->caller->clear();
		if (!self::carriesCredentials($request)) {
			return $this->refuse($request, false);
		}
		$user = $this->userSession->getUser();
		$badToken = false;
		$token = null;
		$sent = [(string)($request->server['PHP_AUTH_PW'] ?? '')];
		if (preg_match('/^Bearer\s(.*)$/is', $request->getHeader('Authorization'), $match) === 1) {
			$bearer = trim($match[1]);
			$token = $this->config->isEnabled() ? $this->tokens->accessToken($bearer) : null;
			if ($user === null) {
				$user = $token === null ? null : $this->userOfToken($token);
				if ($user === null) {
					$badToken = true;
				} else {
					$this->userSession->setVolatileActiveUser($user);
					$this->session->set('user_id', $user->getUID());
					$this->sessionUserSet = true;
				}
			} elseif (TokenService::looksIssued($bearer) && $token?->userId !== $user->getUID()) {
				return $this->refuse($request, true);
			}
			if ($token === null) {
				$sent[] = $bearer;
			}
		}

		if ($user === null) {
			return $this->refuse($request, $badToken);
		}
		// The endpoint is a public page, so Nextcloud no longer checks this before the controller runs.
		if (!$this->appManager->isEnabledForUser(Application::APP_ID, $user)) {
			return new JSONResponse(['message' => 'App is not enabled'], Http::STATUS_PRECONDITION_FAILED);
		}
		$caps = [$token?->maxLevel];
		try {
			foreach ($this->appClients->tokens($this->session->get('app_password'), $sent) as $appPassword) {
				if ($appPassword->getUID() !== $user->getUID()) {
					throw new InvalidTokenException('The app password is another user\'s');
				}
				$caps[] = $this->appClients->limit($appPassword);
			}
		} catch (InvalidTokenException) {
			$this->end();
			return $this->refuse($request, false);
		}
		$this->caller->signedIn(Level::lowestCap(...$caps), $token);
		return $user;
	}

	/**
	 * Ends a sign-in: the client's cap goes, and a token's user id leaves the session, so nothing
	 * after this request sees them.
	 */
	public function end(): void {
		$this->caller->clear();
		if ($this->sessionUserSet) {
			$this->session->remove('user_id');
			$this->sessionUserSet = false;
		}
	}

	/**
	 * Whether the request carries credentials of its own: an Authorization header with the Basic or
	 * Bearer scheme, or the Basic credentials a web server took from that header and passed on only
	 * as PHP_AUTH_USER, which Nextcloud's own Basic login reads too.
	 */
	private static function carriesCredentials(IRequest $request): bool {
		if (preg_match('/^(Basic|Bearer)\s/i', $request->getHeader('Authorization')) === 1) {
			return true;
		}
		return !empty($request->server['PHP_AUTH_USER']);
	}

	private function userOfToken(Token $token): ?IUser {
		$user = $this->userManager->get($token->userId);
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
