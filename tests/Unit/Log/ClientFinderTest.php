<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Log;

use OCA\Chorus\Log\CallingClient;
use OCA\Chorus\Log\ClientFinder;
use OCA\Chorus\OAuth\Client;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\Tests\Unit\OAuth\FakeOAuthStore;
use OCP\Authentication\Exceptions\InvalidTokenException;
use OCP\Authentication\Token\IProvider;
use OCP\Authentication\Token\IToken;
use OCP\ISession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * spec: tool-call-log, "Client".
 */
class ClientFinderTest extends TestCase {
	private FakeOAuthStore $oauth;
	private IProvider&MockObject $appPasswords;
	private LoggerInterface&MockObject $logger;
	/** @var array<string, mixed> */
	private array $session = [];

	protected function setUp(): void {
		$this->oauth = new FakeOAuthStore();
		$this->appPasswords = $this->createMock(IProvider::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function find(?Token $token): CallingClient {
		$session = $this->createMock(ISession::class);
		$session->method('get')->willReturnCallback(fn (string $key): mixed => $this->session[$key] ?? null);
		return (new ClientFinder($session, $this->appPasswords, $this->oauth, $this->logger))->find($token);
	}

	private static function token(): Token {
		return new Token('hash', Token::ACCESS, 'grant-1', 'client-1', 'alice', 2_000_000_000);
	}

	public function testNamesTheOAuthClientOfTheToken(): void {
		$this->oauth->addClient(new Client('client-1', "Claude\n", ['http://127.0.0.1/cb'], 1));
		// A session next to the token does not change whose call it is.
		$this->session = [ClientFinder::APP_PASSWORD_KEY => 'secret'];
		$this->appPasswords->expects($this->never())->method('getToken');
		$this->assertEquals(new CallingClient('oauth', 'grant-1', 'Claude'), $this->find(self::token()));
	}

	public function testAnOAuthClientThatIsGoneHasNoName(): void {
		$this->assertEquals(new CallingClient('oauth', 'grant-1', null), $this->find(self::token()));
	}

	public function testNamesTheAppPasswordOfTheSession(): void {
		$this->session = [ClientFinder::APP_PASSWORD_KEY => 'secret'];
		$appPassword = $this->createMock(IToken::class);
		$appPassword->method('getId')->willReturn(17);
		$appPassword->method('getName')->willReturn('Laptop');
		$this->appPasswords->expects($this->once())->method('getToken')->with('secret')->willReturn($appPassword);
		$this->assertEquals(new CallingClient('app_password', '17', 'Laptop'), $this->find(null));
	}

	public function testAnAppPasswordThatCannotBeReadIsReportedWithoutTheSecret(): void {
		$this->session = [ClientFinder::APP_PASSWORD_KEY => 'secret'];
		$this->appPasswords->method('getToken')->willThrowException(new InvalidTokenException('secret'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->anything(), $this->callback(static fn (array $context): bool => $context === ['reason' => InvalidTokenException::class]));
		$this->assertEquals(new CallingClient('app_password'), $this->find(null));
	}

	public function testAnyOtherSignInIsTheLoginPassword(): void {
		$this->assertEquals(new CallingClient('password'), $this->find(null));
	}
}
