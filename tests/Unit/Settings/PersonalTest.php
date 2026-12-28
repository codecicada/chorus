<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Settings;

use OCA\Chorus\Log\Outcome;
use OCA\Chorus\Settings\Personal;
use OCA\Chorus\Settings\PersonalSection;
use OCP\AppFramework\Services\IInitialState;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * spec: oauth, "Personal settings section"; app-clients, "App passwords in personal settings".
 */
class PersonalTest extends TestCase {
	public function testRendersThePersonalPageInTheChorusSection(): void {
		$state = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(function (string $key, mixed $data) use (&$state): void {
			$state[$key] = $data;
		});
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToOCSRouteAbsolute')->willReturnMap([
			['chorus.oAuthClientsApi.index', [], 'http://nc/ocs/v2.php/apps/chorus/api/v1/oauth/clients'],
			['chorus.appClientsApi.index', [], 'http://nc/ocs/v2.php/apps/chorus/api/v1/app-clients'],
			['chorus.toolCallsApi.index', [], 'http://nc/ocs/v2.php/apps/chorus/api/v1/tool-calls'],
		]);
		$urlGenerator->method('linkToRoute')->with('settings.PersonalSettings.index', ['section' => 'security'])->willReturn('/settings/user/security');

		$personal = new class($initialState, $urlGenerator) extends Personal {
			public bool $assetsAdded = false;

			protected function addAssets(): void {
				$this->assetsAdded = true;
			}
		};
		$response = $personal->getForm();

		$this->assertSame('chorus', $personal->getSection());
		$this->assertSame('settings/personal', $response->getTemplateName());
		$this->assertTrue($personal->assetsAdded);
		$this->assertSame([
			'clientsEndpoint' => 'http://nc/ocs/v2.php/apps/chorus/api/v1/oauth/clients',
			'appClientsEndpoint' => 'http://nc/ocs/v2.php/apps/chorus/api/v1/app-clients',
			'toolCallsEndpoint' => 'http://nc/ocs/v2.php/apps/chorus/api/v1/tool-calls',
		], $state);
		$this->assertSame(['securityUrl' => '/settings/user/security'], $response->getParams());
	}

	public function testTheSectionIsCalledChorus(): void {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('imagePath')->with('chorus', 'app-dark.svg')->willReturn('/custom_apps/chorus/img/app-dark.svg');

		$section = new PersonalSection($l, $urlGenerator);

		$this->assertSame('chorus', $section->getID());
		$this->assertSame('Chorus', $section->getName());
		$this->assertSame('/custom_apps/chorus/img/app-dark.svg', $section->getIcon());
	}

	/**
	 * The script renders untrusted client names: it must never parse them as HTML.
	 */
	public function testTheScriptBuildsTheListWithTextOnly(): void {
		$script = (string)file_get_contents(__DIR__ . '/../../../js/personal-settings.js');
		$this->assertStringContainsString('textContent', $script);
		$this->assertStringContainsString('window.OC.PasswordConfirmation', $script);
		$this->assertStringContainsString('.requirePasswordConfirmation(', $script);
		// Both changes, revoking and setting the level, go through the one function that asks for it.
		$this->assertSame(1, substr_count($script, 'await confirmPassword()'));
		$this->assertStringContainsString("'DELETE'", $script);
		$this->assertStringContainsString("'PUT'", $script);
		foreach (['innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'eval('] as $sink) {
			$this->assertStringNotContainsString($sink, $script, $sink);
		}
	}

	/**
	 * The app password keeps working outside Chorus, which the user must not learn too late.
	 */
	public function testSaysThatTheLimitOfAnAppPasswordCoversChorusOnly(): void {
		$template = (string)file_get_contents(__DIR__ . '/../../../templates/settings/personal.php');
		$this->assertStringContainsString('The limit covers Chorus only', $template);
		$this->assertStringContainsString('WebDAV', $template);
		$this->assertGreaterThan(strpos($template, 'id="chorus-client-list"'), strpos($template, 'id="chorus-app-client-list"'));
	}

	/**
	 * spec: tool-call-log, "Personal settings section". Client names and targets are text that clients
	 * chose, and the page offers no way to change or delete an entry.
	 */
	public function testTheToolCallScriptShowsTextOnlyAndChangesNothing(): void {
		$script = (string)file_get_contents(__DIR__ . '/../../../js/tool-calls.js');
		$this->assertStringContainsString('textContent', $script);
		foreach (['innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'eval(', 'method:', 'DELETE', 'POST', 'PUT'] as $unwanted) {
			$this->assertStringNotContainsString($unwanted, $script, $unwanted);
		}
	}

	public function testTheToolCallsComeLastAndSayWhatIsKept(): void {
		$template = (string)file_get_contents(__DIR__ . '/../../../templates/settings/personal.php');
		preg_match_all('/<div id="([a-z-]+)" class="section">/', $template, $sections);
		$this->assertSame('chorus-tool-calls', end($sections[1]));
		$this->assertStringContainsString('[ToolCallLog::KEEP_DAYS, number_format(CallKind::Change->limit()), number_format(CallKind::Read->limit()), number_format(CallKind::Rejected->limit())]', $template);
	}

	/**
	 * The approval page and the personal page call the lowest level the same.
	 */
	public function testNamesTheReadLevelAsTheApprovalPageDoes(): void {
		$templates = __DIR__ . '/../../../templates/';
		$this->assertStringContainsString("\$l->t('Read only')", (string)file_get_contents($templates . 'oauth/consent.php'));
		$this->assertStringContainsString("data-level-read=\"<?php p(\$l->t('Read only')); ?>\"", (string)file_get_contents($templates . 'settings/personal.php'));
	}

	public function testThePageHasALabelForEveryOutcome(): void {
		$template = (string)file_get_contents(__DIR__ . '/../../../templates/settings/personal.php');
		$script = (string)file_get_contents(__DIR__ . '/../../../js/tool-calls.js');
		foreach (Outcome::cases() as $outcome) {
			$this->assertStringContainsString('data-outcome-' . $outcome->value . '=', $template);
			$this->assertStringContainsString("\t" . $outcome->value . ': text.outcome' . ucfirst($outcome->value), $script);
		}
	}
}
