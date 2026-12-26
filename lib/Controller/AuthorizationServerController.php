<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Controller;

use OCA\Chorus\AppInfo\Application;
use OCA\Chorus\Grants\InvalidGrantInputException;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\OAuth\AuthorizationPageError;
use OCA\Chorus\OAuth\AuthorizationRedirectError;
use OCA\Chorus\OAuth\AuthorizationRequest;
use OCA\Chorus\OAuth\ClientRegistration;
use OCA\Chorus\OAuth\ClientResolver;
use OCA\Chorus\OAuth\OAuthConfig;
use OCA\Chorus\OAuth\OAuthError;
use OCA\Chorus\OAuth\OAuthUrls;
use OCA\Chorus\OAuth\TokenPair;
use OCA\Chorus\OAuth\TokenService;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\ISecureRandom;

/**
 * Chorus's OAuth 2.1 authorization server for MCP clients (spec: oauth).
 *
 * Every route answers 404 while OAuth is off. The authorize routes are public pages so that a user
 * without Chorus gets an OAuth error back at the client rather than Nextcloud's "app not enabled"
 * page; they check the sign-in themselves, and accept only the user's own, no app password.
 * Nextcloud's CSRF and two-factor checks still run.
 */
class AuthorizationServerController extends Controller {
	private const CONSENT_KEY = 'chorus_oauth_consent';

	public function __construct(
		IRequest $request,
		private ClientResolver $clients,
		private ClientRegistration $registration,
		private TokenService $tokens,
		private OAuthConfig $config,
		private OAuthUrls $urls,
		private IUserSession $userSession,
		private IAppManager $appManager,
		private ISession $session,
		private UserSignInGuard $userSignIn,
		private ISecureRandom $random,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/.well-known/oauth-protected-resource')]
	public function protectedResource(): Response {
		if (!$this->config->isEnabled()) {
			return $this->notFound();
		}
		return new JSONResponse([
			'resource' => $this->urls->resource(),
			'authorization_servers' => [$this->urls->issuer()],
			'scopes_supported' => [TokenService::SCOPE],
			'bearer_methods_supported' => ['header'],
			'resource_name' => 'Chorus',
		]);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/.well-known/openid-configuration')]
	public function metadata(): Response {
		if (!$this->config->isEnabled()) {
			return $this->notFound();
		}
		$metadata = [
			'issuer' => $this->urls->issuer(),
			'authorization_endpoint' => $this->urls->authorization(),
			'token_endpoint' => $this->urls->token(),
			'registration_endpoint' => $this->urls->registration(),
			'response_types_supported' => ['code'],
			'grant_types_supported' => ['authorization_code', 'refresh_token'],
			'code_challenge_methods_supported' => ['S256'],
			'token_endpoint_auth_methods_supported' => ['none'],
			'scopes_supported' => [TokenService::SCOPE],
			'authorization_response_iss_parameter_supported' => true,
			'client_id_metadata_document_supported' => true,
		];
		if (!$this->config->isRegistrationEnabled()) {
			unset($metadata['registration_endpoint']);
		}
		return new JSONResponse($metadata);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 3600)]
	#[FrontpageRoute(verb: 'POST', url: '/oauth/register')]
	public function register(): Response {
		if (!$this->config->isEnabled() || !$this->config->isRegistrationEnabled()) {
			return $this->notFound();
		}
		try {
			$metadata = json_decode((string)file_get_contents('php://input'), true, 8, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			$metadata = null;
		}
		if (!is_array($metadata) || array_is_list($metadata)) {
			return $this->oauthError(new OAuthError('invalid_client_metadata', 'The body must be a JSON object'));
		}
		try {
			$client = $this->registration->register($metadata);
		} catch (OAuthError $e) {
			return $this->oauthError($e);
		}
		return $this->noStore(new JSONResponse($client->toMetadata(), Http::STATUS_CREATED));
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/oauth/authorize')]
	public function authorize(): Response {
		if (!$this->config->isEnabled()) {
			return $this->notFound();
		}
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new RedirectResponse($this->urls->login($this->request->getRequestUri()));
		}
		if (!$this->userSignIn->isUserSignIn()) {
			return $this->refuseSignIn();
		}
		try {
			// The one request that fetches a client's metadata document (spec: oauth, "Document fetch").
			$request = $this->check($this->request->getParams(), $user, fetch: true);
		} catch (AuthorizationPageError $e) {
			return $this->errorPage($e->getMessage());
		} catch (AuthorizationRedirectError $e) {
			return new RedirectResponse($e->location($this->urls->issuer()));
		}

		// The decision posts back only this nonce: the request it stands for stays in the session, so a
		// form posted from elsewhere, or a request without this session, cannot approve anything.
		$nonce = $this->random->generate(32, ISecureRandom::CHAR_ALPHANUMERIC);
		$this->session->set(self::CONSENT_KEY, [
			'nonce' => $nonce,
			'params' => [
				'response_type' => 'code',
				// A document client is checked again by its URL, from the client stored by this request.
				'client_id' => $request->client->documentUrl ?? $request->client->clientId,
				'redirect_uri' => $request->redirectUri,
				'code_challenge' => $request->codeChallenge,
				'code_challenge_method' => 'S256',
				'state' => $request->state,
			],
		]);

		$page = new TemplateResponse(Application::APP_ID, 'oauth/consent', [
			'client' => $request->client->name,
			'host' => $request->redirectHost(),
			'clientHost' => $request->client->documentHost(),
			'loopbackOnly' => $request->loopbackOnly(),
			'user' => $user->getDisplayName(),
			'nonce' => $nonce,
			'action' => $this->urls->authorization(),
		], TemplateResponse::RENDER_AS_GUEST);
		// After the form posts, the browser follows a redirect to the client: allow its origin as a form target.
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedFormActionDomain(self::origin($request->redirectUri));
		$page->setContentSecurityPolicy($csp);
		return $page;
	}

	#[PublicPage]
	#[FrontpageRoute(verb: 'POST', url: '/oauth/authorize')]
	public function consent(): Response {
		if (!$this->config->isEnabled()) {
			return $this->notFound();
		}
		$user = $this->userSession->getUser();
		if ($user !== null && !$this->userSignIn->isUserSignIn()) {
			return $this->refuseSignIn();
		}
		$pending = $this->session->get(self::CONSENT_KEY);
		$this->session->remove(self::CONSENT_KEY);
		$nonce = $this->request->getParam('nonce');
		if ($user === null || !is_array($pending) || !is_string($nonce) || !is_string($pending['nonce'] ?? null)
			|| !hash_equals($pending['nonce'], $nonce) || !is_array($pending['params'] ?? null)) {
			return $this->errorPage('This approval has expired. Start again from your MCP client.');
		}
		try {
			// Checked again: the client may be gone, or the user's access may have changed.
			$request = $this->check($pending['params'], $user);
		} catch (AuthorizationPageError $e) {
			return $this->errorPage($e->getMessage());
		} catch (AuthorizationRedirectError $e) {
			return new RedirectResponse($e->location($this->urls->issuer()));
		}

		if ($this->request->getParam('decision') !== 'allow') {
			return new RedirectResponse((new AuthorizationRedirectError('access_denied', 'The user denied access', $request->redirectUri, $request->state))->location($this->urls->issuer()));
		}
		try {
			$maxLevel = Level::chosenCap($this->request->getParam('level'));
		} catch (InvalidGrantInputException) {
			// The page always sends a level, so this form was changed: approve nothing.
			return $this->errorPage('Choose what the client may do. Start again from your MCP client.');
		}
		$code = $this->tokens->issueCode($request->client->clientId, $user->getUID(), $request->redirectUri, $request->codeChallenge, $maxLevel);
		return new RedirectResponse($request->location(['code' => $code], $this->urls->issuer()));
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'POST', url: '/oauth/token')]
	public function token(): Response {
		if (!$this->config->isEnabled()) {
			return $this->notFound();
		}
		$param = fn (string $name): string => is_string($value = $this->request->getParam($name)) ? $value : '';
		try {
			$clientId = $this->tokenClientId($param('client_id'));
			$pair = match ($param('grant_type')) {
				'authorization_code' => $this->exchange($clientId, $param('code'), $param('redirect_uri'), $param('code_verifier')),
				'refresh_token' => $this->refresh($clientId, $param('refresh_token')),
				default => throw new OAuthError('unsupported_grant_type', 'grant_type must be authorization_code or refresh_token'),
			};
		} catch (OAuthError $e) {
			// Not throttled: codes and tokens are too long to guess (see SignIn).
			return $this->oauthError($e);
		}
		return $this->noStore(new JSONResponse($pair->toArray()));
	}

	/**
	 * The stored id of the client a token request names. A document client is named by its URL,
	 * never by its stored id, and is not fetched here (spec: oauth, "Document clients at the token
	 * endpoint").
	 *
	 * @throws OAuthError invalid_client
	 */
	private function tokenClientId(string $clientId): string {
		if ($clientId === '') {
			return '';
		}
		$stored = ClientResolver::storedId($clientId);
		if ($stored === null || (ClientResolver::isDocumentUrl($clientId) && $this->clients->find($clientId) === null)) {
			throw new OAuthError('invalid_client', 'Unknown client');
		}
		return $stored;
	}

	private function exchange(string $clientId, string $code, string $redirectUri, string $verifier): TokenPair {
		if ($clientId === '' || $code === '' || $redirectUri === '' || $verifier === '') {
			throw new OAuthError('invalid_request', 'code, client_id, redirect_uri and code_verifier are required');
		}
		return $this->tokens->exchangeCode($code, $clientId, $redirectUri, $verifier);
	}

	private function refresh(string $clientId, string $refreshToken): TokenPair {
		if ($clientId === '' || $refreshToken === '') {
			throw new OAuthError('invalid_request', 'refresh_token and client_id are required');
		}
		return $this->tokens->refresh($refreshToken, $clientId);
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function check(array $params, IUser $user, bool $fetch = false): AuthorizationRequest {
		return AuthorizationRequest::from($params, $this->clients, $this->urls, $this->appManager->isEnabledForUser(Application::APP_ID, $user), $fetch ? $user : null);
	}

	/**
	 * A program with an app password could approve itself here, so only the user's own sign-in may go on
	 * (spec: oauth, "Only the user approves a client"). No approval stays waiting in the session.
	 */
	private function refuseSignIn(): TemplateResponse {
		$this->session->remove(self::CONSENT_KEY);
		return $this->errorPage('This sign-in uses an app password or another token of a program, which cannot approve an MCP client. Sign in to Nextcloud in a browser, then start again from your MCP client.');
	}

	private function errorPage(string $message): TemplateResponse {
		$page = new TemplateResponse(Application::APP_ID, 'oauth/error', ['message' => $message], TemplateResponse::RENDER_AS_GUEST);
		$page->setStatus(Http::STATUS_BAD_REQUEST);
		return $page;
	}

	private function oauthError(OAuthError $e): JSONResponse {
		return $this->noStore(new JSONResponse($e->toArray(), Http::STATUS_BAD_REQUEST));
	}

	private function noStore(JSONResponse $response): JSONResponse {
		$response->addHeader('Cache-Control', 'no-store');
		$response->addHeader('Pragma', 'no-cache');
		return $response;
	}

	private function notFound(): Response {
		return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
	}

	private static function origin(string $uri): string {
		$parts = parse_url($uri);
		$origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
		return isset($parts['port']) ? $origin . ':' . $parts['port'] : $origin;
	}
}
