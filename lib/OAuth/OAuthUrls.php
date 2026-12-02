<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\OAuth;

use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * The absolute URLs of the endpoint and of the OAuth routes.
 *
 * They follow the form the client used. With pretty URLs on, Nextcloud generates /apps/chorus/...,
 * but a client that connected to /index.php/apps/chorus/mcp compares the metadata's resource with
 * that URL, so it must get /index.php/ URLs back.
 */
class OAuthUrls {
	private const METADATA_SUFFIX = '/.well-known/openid-configuration';

	public function __construct(
		private IURLGenerator $urlGenerator,
		private IRequest $request,
	) {
	}

	/** The MCP endpoint, which is the protected resource. */
	public function resource(): string {
		return $this->absolute('chorus.mcp.handle');
	}

	/** Whether $url names the MCP endpoint, in either form. */
	public function isResource(string $url): bool {
		return self::canonical($url) === self::canonical($this->resource());
	}

	public function resourceMetadata(): string {
		return $this->absolute('chorus.authorizationServer.protectedResource');
	}

	/** The app's own URL, for example https://cloud.example/index.php/apps/chorus. */
	public function issuer(): string {
		$metadata = $this->absolute('chorus.authorizationServer.metadata');
		return str_ends_with($metadata, self::METADATA_SUFFIX) ? substr($metadata, 0, -strlen(self::METADATA_SUFFIX)) : $metadata;
	}

	public function authorization(): string {
		return $this->absolute('chorus.authorizationServer.authorize');
	}

	public function token(): string {
		return $this->absolute('chorus.authorizationServer.token');
	}

	public function registration(): string {
		return $this->absolute('chorus.authorizationServer.register');
	}

	/** Nextcloud's login page, returning to $requestUri, as Nextcloud's own sign-in middleware builds it. */
	public function login(string $requestUri): string {
		return $this->urlGenerator->linkToRoute('core.login.showLoginForm', ['redirect_url' => $requestUri]);
	}

	private function absolute(string $route): string {
		$url = $this->urlGenerator->linkToRouteAbsolute($route);
		$root = rtrim($this->urlGenerator->getAbsoluteURL('/'), '/');
		$viaIndex = str_contains($this->request->getRequestUri(), '/index.php/');
		if ($viaIndex && str_starts_with($url, $root . '/apps/')) {
			return $root . '/index.php' . substr($url, strlen($root));
		}
		return $url;
	}

	private static function canonical(string $url): string {
		return preg_replace('#/index\.php/#', '/', $url, 1) ?? $url;
	}
}
