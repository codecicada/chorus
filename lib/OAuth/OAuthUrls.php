<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

use OCP\IURLGenerator;

/**
 * The absolute URLs of the endpoint and of the OAuth routes, built the same way as the endpoint URL in
 * the OCS capabilities.
 */
class OAuthUrls {
	private const METADATA_SUFFIX = '/.well-known/openid-configuration';

	public function __construct(
		private IURLGenerator $urlGenerator,
	) {
	}

	/** The MCP endpoint, which is the protected resource. */
	public function resource(): string {
		return $this->urlGenerator->linkToRouteAbsolute('chorus.mcp.handle');
	}

	public function resourceMetadata(): string {
		return $this->urlGenerator->linkToRouteAbsolute('chorus.authorizationServer.protectedResource');
	}

	/** The app's own URL, for example https://cloud.example/index.php/apps/chorus. */
	public function issuer(): string {
		$metadata = $this->urlGenerator->linkToRouteAbsolute('chorus.authorizationServer.metadata');
		return str_ends_with($metadata, self::METADATA_SUFFIX) ? substr($metadata, 0, -strlen(self::METADATA_SUFFIX)) : $metadata;
	}

	public function authorization(): string {
		return $this->urlGenerator->linkToRouteAbsolute('chorus.authorizationServer.authorize');
	}

	public function token(): string {
		return $this->urlGenerator->linkToRouteAbsolute('chorus.authorizationServer.token');
	}

	public function registration(): string {
		return $this->urlGenerator->linkToRouteAbsolute('chorus.authorizationServer.register');
	}

	/** Nextcloud's login page, returning to $requestUri, as Nextcloud's own sign-in middleware builds it. */
	public function login(string $requestUri): string {
		return $this->urlGenerator->linkToRoute('core.login.showLoginForm', ['redirect_url' => $requestUri]);
	}
}
