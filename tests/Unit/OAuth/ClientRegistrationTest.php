<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\OAuth;

use OCA\Chorus\OAuth\ClientRegistration;
use OCA\Chorus\OAuth\OAuthError;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * spec: oauth, "Client registration".
 */
class ClientRegistrationTest extends TestCase {
	private FakeOAuthStore $store;
	private ClientRegistration $registration;

	protected function setUp(): void {
		$this->store = new FakeOAuthStore();
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1796000000);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn('client123');
		$this->registration = new ClientRegistration($this->store, $time, $random);
	}

	public function testRegisterAClient(): void {
		$client = $this->registration->register(['client_name' => 'Desk', 'redirect_uris' => ['http://127.0.0.1:33418/callback']]);

		$this->assertSame([
			'client_id' => 'client123',
			'client_id_issued_at' => 1796000000,
			'client_name' => 'Desk',
			'redirect_uris' => ['http://127.0.0.1:33418/callback'],
			'grant_types' => ['authorization_code', 'refresh_token'],
			'response_types' => ['code'],
			'token_endpoint_auth_method' => 'none',
		], $client->toMetadata());
		$this->assertSame($client, $this->store->findClient('client123'));
	}

	/** @return iterable<string, array{string}> */
	public static function acceptedRedirectUris(): iterable {
		yield 'https' => ['https://app.example/callback?x=1'];
		yield 'localhost' => ['http://localhost:6274/oauth/callback'];
		yield 'IPv4 loopback' => ['http://127.0.0.1/cb'];
		yield 'IPv6 loopback' => ['http://[::1]:8080/cb'];
	}

	#[DataProvider('acceptedRedirectUris')]
	public function testAcceptedRedirectUris(string $uri): void {
		$this->assertSame([$uri], $this->registration->register(['redirect_uris' => [$uri]])->redirectUris);
	}

	/** @return iterable<string, array{mixed}> */
	public static function refusedRedirectUris(): iterable {
		yield 'plain http' => [['http://example.com/callback']];
		yield 'fragment' => [['https://app.example/cb#x']];
		yield 'relative' => [['/callback']];
		yield 'other scheme' => [['javascript:alert(1)']];
		yield 'none' => [[]];
		yield 'missing' => [null];
		yield 'not a list' => ['https://app.example/cb'];
		yield 'not a string' => [[42]];
		yield 'loopback lookalike' => [['http://127.0.0.1.evil.example/cb']];
		yield 'backslash in the authority' => [['https://evil.example\@app.example/cb']];
		yield 'backslash in the path' => [['https://app.example\cb']];
		yield 'userinfo' => [['https://evil.example@app.example/cb']];
		yield 'userinfo with password' => [['https://user:pw@app.example/cb']];
		yield 'space' => [['https://app.example /cb']];
		yield 'tab' => [["https://app.exa\tmple/cb"]];
		yield 'newline' => [["https://app.example/cb\n"]];
		yield 'non-ASCII host' => [['https://äpp.example/cb']];
		yield 'percent-encoded host' => [['https://app%2eexample/cb']];
		yield 'empty port' => [['https://app.example:/cb']];
		yield 'one slash' => [['https:/app.example/cb']];
	}

	/** @return iterable<string, array{string}> */
	public static function plainRedirectUris(): iterable {
		yield 'at sign in the path' => ['https://app.example/cb/@x'];
		yield 'port' => ['https://app.example:8443/cb'];
		yield 'upper-case scheme and host' => ['HTTPS://App.Example/cb'];
		yield 'percent-encoded path' => ['https://app.example/c%20b?x=%2F'];
	}

	#[DataProvider('plainRedirectUris')]
	public function testPlainRedirectUrisStayAccepted(string $uri): void {
		$this->assertTrue(ClientRegistration::isAllowedRedirectUri($uri));
	}

	#[DataProvider('refusedRedirectUris')]
	public function testRefusedRedirectUris(mixed $uris): void {
		$this->assertRefused('invalid_redirect_uri', ['redirect_uris' => $uris]);
	}

	public function testConfidentialClientRefused(): void {
		$this->assertRefused('invalid_client_metadata', ['redirect_uris' => ['https://app.example/cb'], 'token_endpoint_auth_method' => 'client_secret_basic']);
	}

	public function testOtherGrantTypesRefused(): void {
		$this->assertRefused('invalid_client_metadata', ['redirect_uris' => ['https://app.example/cb'], 'grant_types' => ['client_credentials']]);
	}

	public function testNameDefaultsAndIsTrimmed(): void {
		$this->assertSame('MCP client', $this->registration->register(['redirect_uris' => ['https://app.example/cb']])->name);
		$this->assertSame(200, mb_strlen($this->registration->register(['redirect_uris' => ['https://app.example/cb'], 'client_name' => str_repeat('é', 300)])->name));
	}

	/**
	 * @param array<string, mixed> $metadata
	 */
	private function assertRefused(string $error, array $metadata): void {
		try {
			$this->registration->register($metadata);
			$this->fail('expected ' . $error);
		} catch (OAuthError $e) {
			$this->assertSame($error, $e->error);
		}
		$this->assertSame([], $this->store->clients);
	}
}
