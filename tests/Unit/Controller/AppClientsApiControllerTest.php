<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

use OCA\Chorus\AppClients\AppClient;
use OCA\Chorus\Controller\AppClientsApiController;
use OCA\Chorus\Controller\UserSignInGuard;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Tests\Unit\AppClients\FakeAppClientStore;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\CORS;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * spec: app-clients, "List own app passwords" and "Change own app password's level". The password
 * confirmation itself is Nextcloud's middleware: smoke and the attribute check cover it.
 */
class AppClientsApiControllerTest extends TestCase {
	private FakeAppClientStore $store;
	private bool $program = false;

	protected function setUp(): void {
		$this->store = new FakeAppClientStore();
		$this->store->clients = [
			1 => new AppClient(1, 'alice', 'Desk <b>', 1000, null),
			2 => new AppClient(2, 'bob', 'Laptop', 1500, Level::Write),
			3 => new AppClient(3, 'alice', 'Phone', 2000, Level::Read),
		];
	}

	private function controller(?string $userId): AppClientsApiController {
		$user = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$guard = $this->createMock(UserSignInGuard::class);
		if ($this->program) {
			$guard->method('requireUserSignIn')->willThrowException(new OCSForbiddenException());
			$guard->method('requireUserToRead')->willThrowException(new OCSForbiddenException());
		}
		return new AppClientsApiController($this->createMock(IRequest::class), $this->store, $userSession, $guard);
	}

	public function testListsOnlyTheSignedInUsersClients(): void {
		$this->assertSame([
			['tokenId' => 3, 'name' => 'Phone', 'lastUsed' => 2000, 'maxLevel' => 'read'],
			['tokenId' => 1, 'name' => 'Desk <b>', 'lastUsed' => 1000, 'maxLevel' => null],
		], $this->controller('alice')->index()->getData());
		$this->assertSame([], $this->controller('carol')->index()->getData());
		$this->assertSame([], $this->controller(null)->index()->getData());
	}

	public function testChangesTheLevelOfTheUsersOwnClient(): void {
		foreach (['read', 'delete', 'write'] as $level) {
			$this->assertSame(['maxLevel' => $level], $this->controller('alice')->update(1, $level)->getData());
			$this->assertSame($level, $this->store->clients[1]->maxLevel?->value);
		}
	}

	public function testAProgramReadsNoList(): void {
		$this->program = true;
		$this->expectException(OCSForbiddenException::class);
		$this->controller('alice')->index();
	}

	/** An app password, a one-time login token or any Bearer token: UserSignInGuard decides which. */
	public function testAProgramChangesNoLevel(): void {
		$this->program = true;
		try {
			$this->controller('alice')->update(3, 'delete');
			$this->fail('expected a 403');
		} catch (OCSForbiddenException) {
		}
		$this->assertSame(Level::Read, $this->store->clients[3]->maxLevel);
	}

	public function testAnotherUsersClientLooksUnknown(): void {
		foreach ([['alice', 2], ['alice', 99], [null, 1]] as [$userId, $tokenId]) {
			try {
				$this->controller($userId)->update($tokenId, 'delete');
				$this->fail('expected a 404 for ' . $tokenId);
			} catch (OCSNotFoundException $e) {
				$this->assertSame('No such app password', $e->getMessage());
			}
		}
		$this->assertSame(Level::Write, $this->store->clients[2]->maxLevel);
	}

	public function testRefusesALevelThatIsNotAChoice(): void {
		foreach (['none', 'admin', '', 'Delete'] as $level) {
			try {
				$this->controller('alice')->update(3, $level);
				$this->fail('expected a 400 for ' . $level);
			} catch (OCSBadRequestException $e) {
				$this->assertSame('The level must be read, write or delete', $e->getMessage());
			}
		}
		$this->assertSame(Level::Read, $this->store->clients[3]->maxLevel);
	}

	public function testRoutesAreForEveryUserAndAChangeNeedsThePassword(): void {
		$routes = [];
		foreach (['index', 'update'] as $method) {
			$reflection = new \ReflectionMethod(AppClientsApiController::class, $method);
			$this->assertCount(1, $reflection->getAttributes(NoAdminRequired::class), $method);
			foreach ([NoCSRFRequired::class, PublicPage::class, CORS::class] as $optOut) {
				$this->assertSame([], $reflection->getAttributes($optOut), $method . ' must not carry ' . $optOut);
			}
			$arguments = $reflection->getAttributes(ApiRoute::class)[0]->getArguments();
			$routes[$method] = [$arguments['verb'], $arguments['url']];
		}
		$this->assertSame(['index' => ['GET', '/api/v1/app-clients'], 'update' => ['PUT', '/api/v1/app-clients/{tokenId}']], $routes);
		$confirm = (new \ReflectionMethod(AppClientsApiController::class, 'update'))->getAttributes(PasswordConfirmationRequired::class);
		$this->assertCount(1, $confirm);
		$this->assertFalse($confirm[0]->newInstance()->getStrict());
	}
}
