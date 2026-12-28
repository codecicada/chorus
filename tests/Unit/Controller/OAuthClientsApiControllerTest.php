<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

use OCA\Chorus\Controller\OAuthClientsApiController;
use OCA\Chorus\Controller\UserSignInGuard;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\OAuth\Client;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\Tests\Unit\OAuth\FakeOAuthStore;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\CORS;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\AppFramework\OCSController;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * spec: oauth, "List own clients", "Revoke own client" and "Change own client's level". The password confirmation itself is
 * Nextcloud's middleware: smoke and the attribute check cover it.
 */
class OAuthClientsApiControllerTest extends TestCase {
	private const NOW = 1_000_000;

	private FakeOAuthStore $store;
	private bool $program = false;

	protected function setUp(): void {
		$this->store = new FakeOAuthStore();
		$this->store->addClient(new Client('desk', 'Desk <b>', ['http://127.0.0.1/cb'], 0));
		$this->store->addClient(new Client('laptop', 'Laptop', ['http://127.0.0.1/cb'], 0));
		$this->store->addToken(new Token('a1', Token::ACCESS, 'g1', 'desk', 'alice', self::NOW + 3600, false));
		$this->store->addToken(new Token('r1', Token::REFRESH, 'g1', 'desk', 'alice', self::NOW + 500, false));
		$this->store->addToken(new Token('a2', Token::ACCESS, 'g2', 'laptop', 'bob', self::NOW + 3600, false, Level::Write));
		$this->store->addToken(new Token('r2', Token::REFRESH, 'g2', 'laptop', 'bob', self::NOW + 700, false, Level::Write));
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
		$guard = $this->createMock(UserSignInGuard::class);
		if ($this->program) {
			$guard->method('requireUserToRead')->willThrowException(new OCSForbiddenException());
		}
		return new OAuthClientsApiController($this->createMock(IRequest::class), $this->store, $session, $time, $guard);
	}

	public function testIsAnOcsController(): void {
		$this->assertInstanceOf(OCSController::class, $this->controller('alice'));
	}

	public function testListsOnlyTheSignedInUsersClients(): void {
		$this->assertSame(
			[['grantId' => 'g1', 'clientName' => 'Desk <b>', 'expires' => self::NOW + 500, 'maxLevel' => null]],
			$this->controller('alice')->index()->getData(),
		);
		$this->assertSame(
			[['grantId' => 'g2', 'clientName' => 'Laptop', 'expires' => self::NOW + 700, 'maxLevel' => 'write']],
			$this->controller('bob')->index()->getData(),
		);
		$this->assertSame([], $this->controller('carol')->index()->getData());
	}

	public function testAProgramReadsNoList(): void {
		$this->program = true;
		$this->expectException(OCSForbiddenException::class);
		$this->controller('alice')->index();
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

	public function testChangesTheLevelOfTheUsersOwnGrant(): void {
		foreach (['read', 'delete', 'write'] as $level) {
			$this->assertSame(['maxLevel' => $level], $this->controller('alice')->update('g1', $level)->getData());
			$this->assertSame($level, $this->store->findToken('a1')->maxLevel?->value);
			$this->assertSame($level, $this->store->findToken('r1')->maxLevel?->value);
			$this->assertSame($level, $this->controller('alice')->index()->getData()[0]['maxLevel']);
		}
	}

	public function testAnotherUsersLevelIsNotChanged(): void {
		foreach (['g2', 'nope', ''] as $grantId) {
			try {
				$this->controller('alice')->update($grantId, 'delete');
				$this->fail('expected a 404 for ' . $grantId);
			} catch (OCSNotFoundException $e) {
				$this->assertSame('No such MCP client', $e->getMessage());
			}
		}
		$this->assertSame(Level::Write, $this->store->findToken('a2')->maxLevel);
		$this->assertSame(Level::Write, $this->store->findToken('r2')->maxLevel);
	}

	public function testRefusesALevelThatIsNotAChoice(): void {
		$this->store->setGrantLevel('alice', 'g1', Level::Read);
		foreach (['none', 'admin', '', 'Delete'] as $level) {
			try {
				$this->controller('alice')->update('g1', $level);
				$this->fail('expected a 400 for ' . $level);
			} catch (OCSBadRequestException $e) {
				$this->assertSame('The level must be read, write or delete', $e->getMessage());
			}
		}
		$this->assertSame(Level::Read, $this->store->findToken('a1')->maxLevel);

		// Nextcloud passes null for a missing parameter without a default, which would be a server error.
		$this->expectException(OCSBadRequestException::class);
		$this->controller('alice')->update('g1');
	}

	public function testNoSignedInUserSeesAndRevokesNothing(): void {
		$this->assertSame([], $this->controller(null)->index()->getData());
		$this->expectException(OCSNotFoundException::class);
		$this->controller(null)->destroy('g1');
	}

	public function testRoutesAreForEveryUserAndChangesNeedThePassword(): void {
		$routes = [];
		foreach (['index', 'destroy', 'update'] as $method) {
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
			'update' => ['PUT', '/api/v1/oauth/clients/{grantId}'],
		], $routes);

		$this->assertSame([], (new \ReflectionMethod(OAuthClientsApiController::class, 'index'))->getAttributes(PasswordConfirmationRequired::class));
		foreach (['destroy', 'update'] as $method) {
			$confirm = (new \ReflectionMethod(OAuthClientsApiController::class, $method))->getAttributes(PasswordConfirmationRequired::class);
			$this->assertCount(1, $confirm, $method);
			$this->assertFalse($confirm[0]->newInstance()->getStrict(), $method);
		}
	}
}
