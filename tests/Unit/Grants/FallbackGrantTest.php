<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Grants;

use OCA\Chorus\Grants\FallbackGrant;
use OCA\Chorus\Grants\InvalidGrantInputException;
use OCA\Chorus\Grants\Level;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * spec: grants, "Fallback grant".
 */
class FallbackGrantTest extends TestCase {
	/** @var array<string, string> */
	private array $config = [];

	private function fallback(): FallbackGrant {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default): string => $this->config["$app.$key"] ?? $default);
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config["$app.$key"] = $value;
			return true;
		});
		return new FallbackGrant($appConfig);
	}

	public function testUnsetIsRead(): void {
		$this->assertSame(Level::Read, $this->fallback()->level());
	}

	public function testSetNoneAndRead(): void {
		$fallback = $this->fallback();
		$this->assertSame(Level::None, $fallback->set('none'));
		$this->assertSame(['chorus.fallback_grant' => 'none'], $this->config);
		$this->assertSame(Level::None, $fallback->level());
		$this->assertSame(Level::Read, $fallback->set('read'));
		$this->assertSame(Level::Read, $fallback->level());
	}

	/** @return iterable<string, array{string}> */
	public static function refused(): iterable {
		yield 'write' => ['write'];
		yield 'delete' => ['delete'];
		yield 'unknown' => ['admin'];
		yield 'empty' => [''];
	}

	#[DataProvider('refused')]
	public function testOnlyNoneOrRead(string $level): void {
		try {
			$this->fallback()->set($level);
			$this->fail('expected a refusal');
		} catch (InvalidGrantInputException $e) {
			$this->assertSame('The fallback must be none or read', $e->getMessage());
		}
		$this->assertSame([], $this->config);
	}

	public function testAStoredValueItCannotUseCountsAsRead(): void {
		// Written by hand with occ config:app:set: never widen beyond read.
		$this->config['chorus.fallback_grant'] = 'delete';
		$this->assertSame(Level::Read, $this->fallback()->level());
	}
}
