<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

use OCA\Chorus\Controller\OAuthSettingsApiController;
use OCA\Chorus\Controller\UserSignInGuard;
use OCA\Chorus\OAuth\OAuthConfig;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * spec: oauth, "OAuth switch" and "Registration switch". Nextcloud's middleware refuses non-admins and enforces the password
 * confirmation: smoke checks both 403s.
 */
class OAuthSettingsApiControllerTest extends TestCase {
	private bool $enabled = false;
	private bool $registration = true;

	private function controller(): OAuthSettingsApiController {
		$config = $this->createMock(OAuthConfig::class);
		$config->method('isEnabled')->willReturnCallback(fn (): bool => $this->enabled);
		$config->method('setEnabled')->willReturnCallback(function (bool $enabled): void {
			$this->enabled = $enabled;
		});
		$config->method('isRegistrationEnabled')->willReturnCallback(fn (): bool => $this->registration);
		$config->method('setRegistrationEnabled')->willReturnCallback(function (bool $registration): void {
			$this->registration = $registration;
		});
		return new OAuthSettingsApiController($this->createMock(IRequest::class), $config, $this->createMock(UserSignInGuard::class));
	}

	public function testReadAndSwitch(): void {
		$this->assertSame(['enabled' => false, 'registration' => true], $this->controller()->show()->getData());
		$this->assertSame(['enabled' => true, 'registration' => true], $this->controller()->update(true)->getData());
		$this->assertTrue($this->enabled);
		$this->assertSame(['enabled' => false, 'registration' => true], $this->controller()->update(false)->getData());
	}

	public function testRegistrationSwitch(): void {
		$this->assertSame(['enabled' => true, 'registration' => false], $this->controller()->update(true, false)->getData());
		$this->assertFalse($this->registration);
		// Left out, registration stays as it is.
		$this->assertSame(['enabled' => true, 'registration' => false], $this->controller()->update(true)->getData());
		$this->assertSame(['enabled' => true, 'registration' => true], $this->controller()->update(true, true)->getData());
	}

	public function testAdminOnlyRoutes(): void {
		$routes = [];
		foreach (['show', 'update'] as $method) {
			$reflection = new \ReflectionMethod(OAuthSettingsApiController::class, $method);
			$this->assertSame([], $reflection->getAttributes(NoAdminRequired::class), $method);
			$this->assertSame([], $reflection->getAttributes(PublicPage::class), $method);
			$arguments = $reflection->getAttributes(ApiRoute::class)[0]->getArguments();
			$routes[$method] = [$arguments['verb'], $arguments['url']];
		}
		$this->assertSame(['show' => ['GET', '/api/v1/oauth'], 'update' => ['POST', '/api/v1/oauth']], $routes);
	}

	public function testSwitchNeedsPasswordConfirmation(): void {
		$update = (new \ReflectionMethod(OAuthSettingsApiController::class, 'update'))->getAttributes(PasswordConfirmationRequired::class);
		$this->assertCount(1, $update);
		$this->assertFalse($update[0]->newInstance()->getStrict());
		$this->assertSame([], (new \ReflectionMethod(OAuthSettingsApiController::class, 'show'))->getAttributes(PasswordConfirmationRequired::class));
	}
}
