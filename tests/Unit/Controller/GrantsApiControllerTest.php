<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

use OCA\Chorus\Controller\GrantsApiController;
use OCA\Chorus\Controller\UserSignInGuard;
use OCA\Chorus\Grants\FallbackGrant;
use OCA\Chorus\Grants\Grant;
use OCA\Chorus\Grants\GrantInput;
use OCA\Chorus\Grants\GrantStore;
use OCA\Chorus\Grants\Level;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\AppApiAdminAccessWithoutUser;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\CORS;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\SubAdminRequired;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCSController;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class GrantsApiControllerTest extends TestCase {
	private GrantStore&MockObject $store;
	private GrantsApiController $controller;
	/** @var array<string, string> app config */
	private array $config = [];

	protected function setUp(): void {
		$this->store = $this->createMock(GrantStore::class);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(function (string $uid): ?IUser {
			// Nextcloud finds a user whatever the letter case of the id.
			if (strtolower($uid) !== 'alice') {
				return null;
			}
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('alice');
			return $user;
		});
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturnCallback(function (string $gid): ?IGroup {
			if ($gid !== 'ops') {
				return null;
			}
			$group = $this->createMock(IGroup::class);
			$group->method('getGID')->willReturn('ops');
			return $group;
		});
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default): string => $this->config[$key] ?? $default);
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$key] = $value;
			return true;
		});
		$this->controller = new GrantsApiController(
			$this->createMock(IRequest::class),
			$this->store,
			new GrantInput($userManager, $groupManager),
			new FallbackGrant($appConfig),
			$this->createMock(UserSignInGuard::class),
		);
	}

	public function testIsAnOcsController(): void {
		$this->assertInstanceOf(OCSController::class, $this->controller);
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function routes(): array {
		return [
			'list' => ['index', 'GET', '/api/v1/grants'],
			'set' => ['set', 'POST', '/api/v1/grants'],
			'remove' => ['remove', 'DELETE', '/api/v1/grants'],
			'fallback' => ['fallback', 'GET', '/api/v1/fallback'],
			'set fallback' => ['setFallback', 'POST', '/api/v1/fallback'],
		];
	}

	/**
	 * Admin only and CSRF-protected: Nextcloud's middleware enforces both unless an attribute opts out.
	 */
	#[DataProvider('routes')]
	public function testEveryRouteIsAdminOnlyAndCsrfProtected(string $method, string $verb, string $url): void {
		$reflection = new \ReflectionMethod(GrantsApiController::class, $method);
		$route = $reflection->getAttributes(ApiRoute::class);
		$this->assertCount(1, $route);
		$this->assertSame(['verb' => $verb, 'url' => $url], $route[0]->getArguments());
		foreach ([
			NoAdminRequired::class, NoCSRFRequired::class, PublicPage::class, SubAdminRequired::class,
			AuthorizedAdminSetting::class, AppApiAdminAccessWithoutUser::class, CORS::class,
		] as $optOut) {
			$this->assertSame([], $reflection->getAttributes($optOut), $method . ' must not carry ' . $optOut);
		}
		$doc = (string)$reflection->getDocComment();
		foreach (['@NoAdminRequired', '@NoCSRFRequired', '@PublicPage', '@SubAdminRequired', '@AuthorizedAdminSetting', '@CORS'] as $annotation) {
			$this->assertStringNotContainsString($annotation, $doc);
		}
	}

	/**
	 * Writes need a recent password confirmation (non-strict); reads need none.
	 */
	public function testWritesNeedPasswordConfirmation(): void {
		$confirmed = [];
		foreach (self::routes() as [$method]) {
			$attributes = (new \ReflectionMethod(GrantsApiController::class, $method))->getAttributes(PasswordConfirmationRequired::class);
			if ($attributes !== []) {
				$this->assertCount(1, $attributes, $method);
				$this->assertFalse($attributes[0]->newInstance()->getStrict(), $method . ' must use non-strict confirmation');
				$confirmed[] = $method;
			}
		}
		$this->assertSame(['set', 'remove', 'setFallback'], $confirmed);
	}

	public function testListsAllGrantsInOccShape(): void {
		$this->store->expects($this->once())->method('list')->with(null)->willReturn([
			new Grant(Grant::TARGET_DEFAULT, null, 'files', Level::Write),
			new Grant(Grant::TARGET_GROUP, 'ops', 'files', Level::Delete),
		]);

		$response = $this->controller->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([
			['app' => 'files', 'target' => 'default', 'id' => null, 'level' => 'write'],
			['app' => 'files', 'target' => 'group', 'id' => 'ops', 'level' => 'delete'],
		], $response->getData());
	}

	public function testListsTheGrantsOfOneApp(): void {
		$this->store->expects($this->once())->method('list')->with('files')->willReturn([]);
		$this->assertSame([], $this->controller->index('files')->getData());
	}

	public function testRefusesToListAnInvalidAppId(): void {
		$this->store->expects($this->never())->method('list');
		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Invalid app id: My-App');
		$this->controller->index('My-App');
	}

	/**
	 * @return array<string, array{?string, ?string, bool, string, ?string}>
	 */
	public static function targets(): array {
		return [
			'user' => ['alice', null, false, Grant::TARGET_USER, 'alice'],
			'group' => [null, 'ops', false, Grant::TARGET_GROUP, 'ops'],
			'default' => [null, null, true, Grant::TARGET_DEFAULT, null],
		];
	}

	#[DataProvider('targets')]
	public function testSetsAGrant(?string $user, ?string $group, bool $default, string $type, ?string $id): void {
		$this->store->expects($this->once())->method('set')->with($type, $id, 'files', Level::Delete);

		$response = $this->controller->set('files', 'delete', $user, $group, $default);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['app' => 'files', 'target' => $type, 'id' => $id, 'level' => 'delete'], $response->getData());
	}

	#[DataProvider('targets')]
	public function testRemovesAGrant(?string $user, ?string $group, bool $default, string $type, ?string $id): void {
		$this->store->expects($this->once())->method('remove')->with($type, $id, 'files')->willReturn(true);

		$response = $this->controller->remove('files', $user, $group, $default);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['removed' => true], $response->getData());
	}

	public function testRemovingAMissingGrantSucceeds(): void {
		$this->store->method('remove')->willReturn(false);
		$response = $this->controller->remove('files', 'alice');
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['removed' => false], $response->getData());
	}

	/**
	 * The same input occ refuses, with the same message.
	 *
	 * @return array<string, array{string, string, ?string, ?string, bool, string}>
	 */
	public static function refusedSets(): array {
		$count = 'Give exactly one of --user, --group or --default';
		return [
			'invalid app id' => ['My-App', 'read', null, null, true, 'Invalid app id: My-App'],
			'unknown level' => ['files', 'admin', 'alice', null, false, 'Unknown level: admin'],
			'unknown user' => ['files', 'read', 'nobody', null, false, 'Unknown user: nobody'],
			'unknown group' => ['files', 'read', null, 'nobody', false, 'Unknown group: nobody'],
			'two targets' => ['files', 'read', 'alice', null, true, $count],
			'no target' => ['files', 'read', null, null, false, $count],
		];
	}

	#[DataProvider('refusedSets')]
	public function testRefusesASetLikeOcc(string $app, string $level, ?string $user, ?string $group, bool $default, string $message): void {
		$this->store->expects($this->never())->method('set');
		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage($message);
		$this->controller->set($app, $level, $user, $group, $default);
	}

	/**
	 * @return array<string, array{string, ?string, ?string, bool, string}>
	 */
	public static function refusedRemoves(): array {
		return [
			'invalid app id' => ['My-App', null, null, true, 'Invalid app id: My-App'],
			'unknown user' => ['files', 'nobody', null, false, 'Unknown user: nobody'],
			'unknown group' => ['files', null, 'nobody', false, 'Unknown group: nobody'],
			'two targets' => ['files', 'alice', 'ops', false, 'Give exactly one of --user, --group or --default'],
		];
	}

	#[DataProvider('refusedRemoves')]
	public function testRefusesARemoveLikeOcc(string $app, ?string $user, ?string $group, bool $default, string $message): void {
		$this->store->expects($this->never())->method('remove');
		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage($message);
		$this->controller->remove($app, $user, $group, $default);
	}

	// spec: grants, "Fallback grant"

	public function testReadsAndSetsTheFallback(): void {
		$this->assertSame(['level' => 'read'], $this->controller->fallback()->getData());
		$this->assertSame(['level' => 'none'], $this->controller->setFallback('none')->getData());
		$this->assertSame(['fallback_grant' => 'none'], $this->config);
		$this->assertSame(['level' => 'none'], $this->controller->fallback()->getData());
	}

	public function testRefusesADestructiveFallback(): void {
		try {
			$this->controller->setFallback('delete');
			$this->fail('expected a refusal');
		} catch (OCSBadRequestException $e) {
			$this->assertSame('The fallback must be none or read', $e->getMessage());
		}
		$this->assertSame([], $this->config);
	}
}
