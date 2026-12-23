<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Files\Documents;

use OCA\Chorus\Providers\Files\Documents\DocumentException;
use OCA\Chorus\Providers\Files\Documents\MarkupGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The file reaches the guard in chunks, so every case runs whole and cut at each byte.
 */
class MarkupGuardTest extends TestCase {
	/** @return array<string, array{int}> */
	public static function chunks(): array {
		return ['whole' => [1_000_000], 'cut at each byte' => [1], 'cut at every 100th byte' => [100]];
	}

	#[DataProvider('chunks')]
	public function testRefusesADoctype(int $size): void {
		$this->expectExceptionObject(DocumentException::documentType());
		self::check('<?xml version="1.0"?><!-- \' --><!DOCTYPE d><d/>', $size);
	}

	#[DataProvider('chunks')]
	public function testRefusesTooManyAttributesOnOneElement(int $size): void {
		$this->expectExceptionObject(DocumentException::limit('attributes on an element', MarkupGuard::MAX_ATTRIBUTES));
		self::check('<!-- it\'s <d a="--><d ' . str_repeat('a=">" b=\'"\' ', 125) . 'c=""/><e/>', $size);
	}

	#[DataProvider('chunks')]
	public function testAcceptsTheMostAttributesOnEveryElementAndQuotesInText(int $size): void {
		$element = '<d ' . str_repeat('a=">" b=\'"\' ', 125) . '>' . str_repeat('"quoted" ', 1000) . '</d>';

		$this->expectNotToPerformAssertions();
		self::check('<e>' . $element . $element . '</e>', $size);
	}

	private static function check(string $xml, int $size): void {
		$guard = new MarkupGuard();
		foreach (str_split($xml, $size) as $chunk) {
			$guard->check($chunk);
		}
	}
}
