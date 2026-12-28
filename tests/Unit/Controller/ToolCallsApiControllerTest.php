<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

use OCA\Chorus\Controller\ToolCallsApiController;
use OCA\Chorus\Log\CallingClient;
use OCA\Chorus\Log\CallKind;
use OCA\Chorus\Log\Outcome;
use OCA\Chorus\Tests\Unit\Log\FakeToolCallStore;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * spec: tool-call-log, "Read own entries".
 */
class ToolCallsApiControllerTest extends TestCase {
	private FakeToolCallStore $store;
	private bool $appPassword = false;
	private string $authorization = '';

	protected function setUp(): void {
		$this->store = new FakeToolCallStore();
		foreach (['alice', 'bob', 'alice', 'alice'] as $user) {
			$this->store->add($user, 1_800_000_000, new CallingClient(CallingClient::LOGIN_PASSWORD), 'files_read', ['path' => "/$user.md"], Outcome::Ok, CallKind::Read);
		}
	}

	private function controller(?string $userId = 'alice'): ToolCallsApiController {
		$session = $this->createMock(ISession::class);
		$session->method('exists')->willReturnCallback(fn (string $key): bool => $key === 'app_password' && $this->appPassword);
		$userSession = $this->createMock(IUserSession::class);
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$userSession->method('getUser')->willReturn($user);
		}
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(fn (string $name): string => $name === 'Authorization' ? $this->authorization : '');
		return new ToolCallsApiController($request, $this->store, $userSession, $session);
	}

	public function testPagesThroughTheUsersOwnEntries(): void {
		$first = $this->controller()->index(0, 2)->getData();
		$this->assertSame([4, 3], array_column($first['items'], 'id'));
		$this->assertSame(3, $first['next']);
		$last = $this->controller()->index($first['next'], 2)->getData();
		$this->assertSame([1], array_column($last['items'], 'id'));
		$this->assertNull($last['next']);
		$this->assertSame([2], array_column($this->controller('bob')->index()->getData()['items'], 'id'));
	}

	public function testAFullLastPageHasNoNext(): void {
		$this->assertNull($this->controller()->index(0, 3)->getData()['next']);
	}

	public function testKeepsTheLimitBetween1And100(): void {
		$this->assertCount(1, $this->controller()->index(0, 0)->getData()['items']);
		for ($i = 0; $i < 150; $i++) {
			$this->store->add('alice', 1_800_000_000, new CallingClient(CallingClient::LOGIN_PASSWORD), 'files_read', [], Outcome::Ok, CallKind::Read);
		}
		$this->assertCount(100, $this->controller()->index(0, 5000)->getData()['items']);
	}

	public function testRefusesAnAppPassword(): void {
		$this->appPassword = true;
		$this->expectException(OCSForbiddenException::class);
		$this->controller()->index();
	}

	/**
	 * A sign-in app such as user_oidc can accept tokens of its own, which leave no app password in the session.
	 */
	public function testRefusesAnyBearerToken(): void {
		$this->authorization = 'bearer some-token';
		$this->expectException(OCSForbiddenException::class);
		$this->controller()->index();
	}

	public function testShowsNothingWithoutAUser(): void {
		$this->assertSame(['items' => [], 'next' => null], $this->controller(null)->index()->getData());
	}

	/**
	 * Reading is all the API offers: with a way to delete entries, a client could erase its tracks.
	 */
	public function testTheOnlyRouteReads(): void {
		$routes = [];
		foreach ((new \ReflectionClass(ToolCallsApiController::class))->getMethods() as $method) {
			foreach ($method->getAttributes(ApiRoute::class) as $attribute) {
				$routes[$method->getName()] = $attribute->newInstance()->getVerb() . ' ' . $attribute->newInstance()->getUrl();
				$this->assertCount(1, $method->getAttributes(NoAdminRequired::class));
			}
		}
		$this->assertSame(['index' => 'GET /api/v1/tool-calls'], $routes);
	}
}
