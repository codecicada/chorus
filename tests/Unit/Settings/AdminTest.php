<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Settings;

use OCA\Chorus\Grants\FallbackGrant;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\OAuth\OAuthConfig;
use OCA\Chorus\Settings\Admin;
use OCA\Chorus\Settings\AdminSection;
use OCA\Chorus\Tools\ToolRegistry;
use OCP\AppFramework\Services\IInitialState;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

class AdminTest extends TestCase {
	public function testRendersTheAdminPageInTheChorusSection(): void {
		$state = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(function (string $key, mixed $data) use (&$state): void {
			$state[$key] = $data;
		});
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToOCSRouteAbsolute')->willReturnMap([
			['chorus.grantsApi.index', [], 'http://nc/ocs/v2.php/apps/chorus/api/v1/grants'],
			['chorus.oAuthSettingsApi.show', [], 'http://nc/ocs/v2.php/apps/chorus/api/v1/oauth'],
			['chorus.grantsApi.fallback', [], 'http://nc/ocs/v2.php/apps/chorus/api/v1/fallback'],
		]);
		$fallback = $this->createMock(FallbackGrant::class);
		$fallback->method('level')->willReturn(Level::None);
		$oauth = $this->createMock(OAuthConfig::class);
		$oauth->method('isEnabled')->willReturn(true);
		$oauth->method('isRegistrationEnabled')->willReturn(false);
		$registry = $this->createMock(ToolRegistry::class);
		$registry->method('appIds')->willReturn(['files']);

		$admin = new class($initialState, $urlGenerator, $registry, $oauth, $fallback) extends Admin {
			public bool $assetsAdded = false;

			protected function addAssets(): void {
				$this->assetsAdded = true;
			}
		};
		$response = $admin->getForm();

		$this->assertSame('chorus', $admin->getSection());
		$this->assertSame('settings/admin', $response->getTemplateName());
		$this->assertSame(['fallback' => 'none'], $response->getParams());
		$this->assertTrue($admin->assetsAdded);
		$this->assertSame([
			'endpoint' => 'http://nc/ocs/v2.php/apps/chorus/api/v1/grants',
			'apps' => ['files'],
			'levels' => ['none', 'read', 'write', 'delete'],
			'oauthEndpoint' => 'http://nc/ocs/v2.php/apps/chorus/api/v1/oauth',
			'oauthEnabled' => true,
			'oauthRegistration' => false,
			'fallbackEndpoint' => 'http://nc/ocs/v2.php/apps/chorus/api/v1/fallback',
		], $state);
	}

	public function testTheSectionIsCalledChorus(): void {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('imagePath')->with('chorus', 'app-dark.svg')->willReturn('/custom_apps/chorus/img/app-dark.svg');

		$section = new AdminSection($l, $urlGenerator);

		$this->assertSame('chorus', $section->getID());
		$this->assertSame('Chorus', $section->getName());
		$this->assertSame('/custom_apps/chorus/img/app-dark.svg', $section->getIcon());
	}
}
