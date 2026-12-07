<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

use OCA\Chorus\Controller\OAuthClientsApiController;
use OCA\Chorus\OAuth\Client;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\Tests\Unit\OAuth\FakeOAuthStore;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\CORS;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\AppFramework\OCSController;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * spec: oauth, "List own clients" and "Revoke own client". The password confirmation itself is
 * Nextcloud's middleware: smoke and the attribute check cover it.
 */
class OAuthClientsApiControllerTest extends TestCase {
	private const NOW = 1_000_000;

	private FakeOAuthStore $store;

	protected function setUp(): void {
		$this->store = new FakeOAuthStore();
		$this->store->addClient(new Client('desk', 'Desk <b>', ['http://127.0.0.1/cb'], 0));
		$this->store->addClient(new Client('laptop', 'Laptop', ['http://127.0.0.1/cb'], 0));
		$this->store->addToken(new Token('a1', Token::ACCESS, 'g1', 'desk', 'alice', self::NOW + 3600, false));
		$this->store->addToken(new Token('r1', Token::REFRESH, 'g1', 'desk', 'alice', self::NOW + 500, false));
		$this->store->addToken(new Token('a2', Token::ACCESS, 'g2', 'laptop', 'bob', self::NOW + 3600, false));
		$this->store->addToken(new Token('r2', Token::REFRESH, 'g2', 'laptop', 'bob', self::NOW + 700, false));
	}

	private function controller(?string $userId): OAuthClientsApiController {
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}
		$session->method('getUser')->willReturn($user);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		return new OAuthClientsApiController($this->createMock(IRequest::class), $this->store, $session, $time);
	}

	public function testIsAnOcsController(): void {
		$this->assertInstanceOf(OCSController::class, $this->controller('alice'));
	}

	public function testListsOnlyTheSignedInUsersClients(): void {
		$this->assertSame(
			[['grantId' => 'g1', 'clientName' => 'Desk <b>', 'expires' => self::NOW + 500]],
			$this->controller('alice')->index()->getData(),
		);
		$this->assertSame(
			[['grantId' => 'g2', 'clientName' => 'Laptop', 'expires' => self::NOW + 700]],
			$this->controller('bob')->index()->getData(),
		);
		$this->assertSame([], $this->controller('carol')->index()->getData());
	}

	public function testRevokesTheUsersOwnGrant(): void {
		$this->assertSame(['revoked' => true], $this->controller('alice')->destroy('g1')->getData());
		$this->assertNull($this->store->findToken('a1'));
		$this->assertNull($this->store->findToken('r1'));
		$this->assertNotNull($this->store->findToken('a2'));
		$this->assertSame([], $this->controller('alice')->index()->getData());
	}

	public function testAnotherUsersGrantLooksUnknown(): void {
		$foreign = null;
		try {
			$this->controller('alice')->destroy('g2');
		} catch (OCSNotFoundException $e) {
			$foreign = $e->getMessage();
		}
		$unknown = null;
		try {
			$this->controller('alice')->destroy('nope');
		} catch (OCSNotFoundException $e) {
			$unknown = $e->getMessage();
		}
		$this->assertSame('No such MCP client', $foreign);
		$this->assertSame($foreign, $unknown);
		$this->assertNotNull($this->store->findToken('a2'));
		$this->assertNotNull($this->store->findToken('r2'));
	}

	public function testNoSignedInUserSeesAndRevokesNothing(): void {
		$this->assertSame([], $this->controller(null)->index()->getData());
		$this->expectException(OCSNotFoundException::class);
		$this->controller(null)->destroy('g1');
	}

	public function testRoutesAreForEveryUserAndRevokingNeedsThePassword(): void {
		$routes = [];
		foreach (['index', 'destroy'] as $method) {
			$reflection = new \ReflectionMethod(OAuthClientsApiController::class, $method);
			$this->assertCount(1, $reflection->getAttributes(NoAdminRequired::class), $method);
			foreach ([NoCSRFRequired::class, PublicPage::class, CORS::class] as $optOut) {
				$this->assertSame([], $reflection->getAttributes($optOut), $method . ' must not carry ' . $optOut);
			}
			$arguments = $reflection->getAttributes(ApiRoute::class)[0]->getArguments();
			$routes[$method] = [$arguments['verb'], $arguments['url']];
		}
		$this->assertSame([
			'index' => ['GET', '/api/v1/oauth/clients'],
			'destroy' => ['DELETE', '/api/v1/oauth/clients/{grantId}'],
		], $routes);

		$this->assertSame([], (new \ReflectionMethod(OAuthClientsApiController::class, 'index'))->getAttributes(PasswordConfirmationRequired::class));
		$confirm = (new \ReflectionMethod(OAuthClientsApiController::class, 'destroy'))->getAttributes(PasswordConfirmationRequired::class);
		$this->assertCount(1, $confirm);
		$this->assertFalse($confirm[0]->newInstance()->getStrict());
	}
}
