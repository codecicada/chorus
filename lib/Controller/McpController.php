<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Controller;

use OCA\Chorus\AppInfo\Application;
use OCA\Chorus\Mcp\JsonRpcException;
use OCA\Chorus\Mcp\McpServer;
use OCA\Chorus\Mcp\SignIn;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUser;
use OCP\Security\ITrustedDomainHelper;

/**
 * The MCP Streamable HTTP endpoint: /index.php/apps/chorus/mcp.
 *
 * Clients sign in with an app password (HTTP Basic), which Nextcloud checks before this controller
 * runs, or, with OAuth on, with a Chorus access token. The route is a public page so that a Bearer
 * token Nextcloud does not know reaches Chorus. SignIn refuses an unauthenticated request as
 * Nextcloud would, and also refuses a browser session that sends no Authorization header.
 */
class McpController extends Controller {
	/** The largest request body Chorus reads: 8 MiB. */
	public const MAX_BODY_BYTES = 8 * 1024 * 1024;

	public function __construct(
		IRequest $request,
		private McpServer $server,
		private SignIn $signIn,
		private ITrustedDomainHelper $trustedDomainHelper,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Nextcloud's rate-limit middleware runs before this controller. A request Nextcloud signed in
	 * (app password, or a browser session SignIn then refuses) counts against UserRateLimit, per
	 * user. Any other request, a Chorus access token included, since SignIn signs it in only here,
	 * counts against AnonRateLimit, per client IP address (per subnet for IPv6). Over the limit,
	 * Nextcloud answers 429.
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 600, period: 60)]
	#[FrontpageRoute(verb: 'POST', url: '/mcp')]
	public function handle(): Response {
		$user = $this->signIn->signIn($this->request);
		if ($user instanceof Response) {
			return $user;
		}
		try {
			return $this->serve($user);
		} finally {
			// A token sign-in holds the user in this request's session; it must not outlive the request.
			$this->signIn->end();
		}
	}

	private function serve(IUser $user): Response {
		// The MCP spec requires an Origin check against DNS rebinding. It runs after sign-in, so an
		// unauthenticated request gets 401 whatever its Origin.
		$origin = $this->request->getHeader('Origin');
		if ($origin !== '' && !$this->trustedDomainHelper->isTrustedUrl($origin)) {
			return $this->jsonRpcError(Http::STATUS_FORBIDDEN, JsonRpcException::INVALID_REQUEST, 'Origin not allowed');
		}

		// Read one byte past the limit, and no more, to tell a body over it from one at it.
		$body = $this->readBody(self::MAX_BODY_BYTES + 1);
		if (strlen($body) > self::MAX_BODY_BYTES) {
			return $this->jsonRpcError(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, JsonRpcException::INVALID_REQUEST, 'Request too large');
		}

		try {
			$message = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return $this->jsonRpcError(Http::STATUS_BAD_REQUEST, JsonRpcException::PARSE_ERROR, 'Parse error');
		}

		// An initialize request negotiates the version in its body, so it ignores the header.
		$isInitialize = is_array($message) && ($message['method'] ?? null) === 'initialize' && array_key_exists('id', $message);
		$protocolVersion = $this->request->getHeader('MCP-Protocol-Version');
		if (!$isInitialize && $protocolVersion !== '' && !$this->server->isSupportedProtocolVersion($protocolVersion)) {
			return $this->jsonRpcError(Http::STATUS_BAD_REQUEST, JsonRpcException::INVALID_REQUEST, 'Unsupported MCP-Protocol-Version: ' . $protocolVersion);
		}

		$response = $this->server->handle($message, $user);
		if ($response === null) {
			$accepted = new Response();
			$accepted->setStatus(Http::STATUS_ACCEPTED);
			return $accepted;
		}
		return new JSONResponse($response);
	}

	/**
	 * Chorus offers no server-to-client stream, so GET answers 405 as the Streamable HTTP transport allows.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 600, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/mcp')]
	public function stream(): Response {
		return $this->methodNotAllowed();
	}

	/**
	 * Chorus keeps no MCP session, so there is nothing to end.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 600, period: 60)]
	#[FrontpageRoute(verb: 'DELETE', url: '/mcp')]
	public function endSession(): Response {
		return $this->methodNotAllowed();
	}

	private function methodNotAllowed(): Response {
		$response = new Response();
		$response->setStatus(Http::STATUS_METHOD_NOT_ALLOWED);
		$response->addHeader('Allow', 'POST');
		return $response;
	}

	/**
	 * At most $maxBytes of the request body, so a large body never sits in memory whole.
	 */
	private function readBody(int $maxBytes): string {
		$input = fopen('php://input', 'rb');
		if ($input === false) {
			return '';
		}
		try {
			return (string)stream_get_contents($input, $maxBytes);
		} finally {
			fclose($input);
		}
	}

	private function jsonRpcError(int $status, int $code, string $message): JSONResponse {
		return new JSONResponse($this->server->error(null, $code, $message), $status);
	}
}
