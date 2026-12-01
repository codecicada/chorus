<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Settings;

use OCA\Chorus\Settings\Admin;
use OCA\Chorus\Settings\AdminSection;
use OCA\Chorus\Tools\ToolRegistry;
use OCP\AppFramework\Services\IInitialState;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

class AdminTest extends TestCase {
	public function testRendersTheGrantsPageInTheChorusSection(): void {
		$state = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(function (string $key, mixed $data) use (&$state): void {
			$state[$key] = $data;
		});
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->expects($this->once())->method('linkToOCSRouteAbsolute')->with('chorus.grantsApi.index')
			->willReturn('http://nc/ocs/v2.php/apps/chorus/api/v1/grants');
		$registry = $this->createMock(ToolRegistry::class);
		$registry->method('appIds')->willReturn(['files']);

		$admin = new class($initialState, $urlGenerator, $registry) extends Admin {
			public bool $assetsAdded = false;

			protected function addAssets(): void {
				$this->assetsAdded = true;
			}
		};
		$response = $admin->getForm();

		$this->assertSame('chorus', $admin->getSection());
		$this->assertSame('settings/admin', $response->getTemplateName());
		$this->assertSame(['fallback' => 'read'], $response->getParams());
		$this->assertTrue($admin->assetsAdded);
		$this->assertSame([
			'endpoint' => 'http://nc/ocs/v2.php/apps/chorus/api/v1/grants',
			'apps' => ['files'],
			'levels' => ['none', 'read', 'write', 'delete'],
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
