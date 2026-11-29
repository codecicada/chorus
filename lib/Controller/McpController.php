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
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Security\ITrustedDomainHelper;

/**
 * The MCP Streamable HTTP endpoint: /index.php/apps/chorus/mcp.
 *
 * Nextcloud authenticates the request before this controller runs. Clients send an app password
 * with HTTP Basic auth. An unauthenticated request gets a 401 from Nextcloud.
 */
class McpController extends Controller {
	public function __construct(
		IRequest $request,
		private McpServer $server,
		private IUserSession $userSession,
		private ITrustedDomainHelper $trustedDomainHelper,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'POST', url: '/mcp')]
	public function handle(): Response {
		// The MCP spec requires an Origin check against DNS rebinding.
		$origin = $this->request->getHeader('Origin');
		if ($origin !== '' && !$this->trustedDomainHelper->isTrustedUrl($origin)) {
			return $this->jsonRpcError(Http::STATUS_FORBIDDEN, JsonRpcException::INVALID_REQUEST, 'Origin not allowed');
		}

		// Defence in depth: Nextcloud's sign-in middleware answers unauthenticated requests with 401
		// before this controller runs.
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->jsonRpcError(Http::STATUS_UNAUTHORIZED, JsonRpcException::INVALID_REQUEST, 'Not signed in');
		}

		try {
			$message = json_decode((string)file_get_contents('php://input'), true, 64, JSON_THROW_ON_ERROR);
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
	#[FrontpageRoute(verb: 'GET', url: '/mcp')]
	public function stream(): Response {
		return $this->methodNotAllowed();
	}

	/**
	 * Chorus keeps no MCP session, so there is nothing to end.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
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

	private function jsonRpcError(int $status, int $code, string $message): JSONResponse {
		return new JSONResponse($this->server->error(null, $code, $message), $status);
	}
}
