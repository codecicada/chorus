<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\OAuth;

use OCA\Chorus\OAuth\OAuthUrls;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The URLs follow the form the client used: MCP clients compare the metadata's resource with the
 * URL they connected to, so a client that came through /index.php/ must see /index.php/ URLs.
 */
class OAuthUrlsTest extends TestCase {
	private function urls(string $requestUri, string $root = 'https://cloud.example', bool $prettyUrls = true): OAuthUrls {
		$generator = $this->createMock(IURLGenerator::class);
		$generator->method('getAbsoluteURL')->with('/')->willReturn($root . '/');
		$generator->method('linkToRouteAbsolute')->willReturnCallback(static fn (string $route): string => $root . ($prettyUrls ? '' : '/index.php') . match ($route) {
			'chorus.mcp.handle' => '/apps/chorus/mcp',
			'chorus.authorizationServer.protectedResource' => '/apps/chorus/.well-known/oauth-protected-resource',
			'chorus.authorizationServer.metadata' => '/apps/chorus/.well-known/openid-configuration',
			'chorus.authorizationServer.authorize' => '/apps/chorus/oauth/authorize',
			'chorus.authorizationServer.token' => '/apps/chorus/oauth/token',
			'chorus.authorizationServer.register' => '/apps/chorus/oauth/register',
		});
		$request = $this->createMock(IRequest::class);
		$request->method('getRequestUri')->willReturn($requestUri);
		return new OAuthUrls($generator, $request);
	}

	/** @return iterable<string, array{string, string, bool, string}> */
	public static function forms(): iterable {
		yield 'client used index.php, pretty URLs on' => ['/index.php/apps/chorus/mcp', 'https://cloud.example', true, 'https://cloud.example/index.php/apps/chorus'];
		yield 'client used pretty URLs' => ['/apps/chorus/mcp', 'https://cloud.example', true, 'https://cloud.example/apps/chorus'];
		yield 'pretty URLs off' => ['/apps/chorus/mcp', 'https://cloud.example', false, 'https://cloud.example/index.php/apps/chorus'];
		yield 'in a subfolder' => ['/nextcloud/index.php/apps/chorus/mcp', 'https://cloud.example/nextcloud', true, 'https://cloud.example/nextcloud/index.php/apps/chorus'];
	}

	#[DataProvider('forms')]
	public function testUrlsFollowTheFormTheClientUsed(string $requestUri, string $root, bool $prettyUrls, string $issuer): void {
		$urls = $this->urls($requestUri, $root, $prettyUrls);

		$this->assertSame($issuer, $urls->issuer());
		$this->assertSame($issuer . '/mcp', $urls->resource());
		$this->assertSame($issuer . '/.well-known/oauth-protected-resource', $urls->resourceMetadata());
		$this->assertSame($issuer . '/oauth/authorize', $urls->authorization());
		$this->assertSame($issuer . '/oauth/token', $urls->token());
		$this->assertSame($issuer . '/oauth/register', $urls->registration());
	}

	public function testIsResourceAcceptsBothForms(): void {
		$urls = $this->urls('/apps/chorus/oauth/authorize');
		$this->assertTrue($urls->isResource('https://cloud.example/apps/chorus/mcp'));
		$this->assertTrue($urls->isResource('https://cloud.example/index.php/apps/chorus/mcp'));
		$this->assertFalse($urls->isResource('https://other.example/apps/chorus/mcp'));
		$this->assertFalse($urls->isResource('https://cloud.example/apps/chorus/mcp/x'));
	}
}
