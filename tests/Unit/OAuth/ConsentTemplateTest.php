<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\OAuth;

use OCP\IL10N;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * The approval page (spec: oauth, "Cap on a client"), rendered with stand-ins for Nextcloud's p() and style().
 */
class ConsentTemplateTest extends TestCase {
	private function render(string $client): \DOMDocument {
		if (!function_exists('p')) {
			eval('function p($text): void { echo htmlspecialchars((string)$text, ENT_QUOTES); } function style(string $app, string $file): void {}');
		}
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$_ = ['client' => $client, 'host' => '127.0.0.1', 'clientHost' => null, 'loopbackOnly' => true, 'user' => 'Alice', 'nonce' => 'n', 'action' => '/authorize', 'requesttoken' => 't'];
		ob_start();
		include __DIR__ . '/../../../templates/oauth/consent.php';
		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="utf-8">' . ob_get_clean(), LIBXML_NOERROR);
		return $document;
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testOffersTheLevelsWithReadPreselected(): void {
		$levels = [];
		foreach ((new \DOMXPath($this->render('Desk')))->query('//form//input[@type="radio"][@name="level"]') as $input) {
			$levels[$input->getAttribute('value')] = $input->hasAttribute('checked');
		}
		$this->assertSame(['read' => true, 'write' => false, 'delete' => false], $levels);
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testShowsTheClientsNameAsText(): void {
		$document = $this->render('<img src=x onerror=alert(1)>');
		$this->assertSame(0, $document->getElementsByTagName('img')->length);
		$this->assertStringContainsString('<img src=x onerror=alert(1)>', $document->textContent);
	}
}
