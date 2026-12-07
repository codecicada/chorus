<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit;

use OCA\Chorus\Capabilities;
use OCA\Chorus\Provider\Contract;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

class CapabilitiesTest extends TestCase {
	/** @return array<string, mixed> */
	private function capabilities(): array {
		$urlGenerator = $this->createMock(IURLGenerator::class);
		// chorus.mcp.handle is McpController::handle(), routed at POST /mcp.
		$urlGenerator->method('linkToRouteAbsolute')
			->willReturnCallback(static fn (string $route): string => match ($route) {
				'chorus.mcp.handle' => 'https://cloud.example/index.php/apps/chorus/mcp',
				default => 'https://cloud.example/index.php/wrong-route',
			});

		$capabilities = (new Capabilities($urlGenerator))->getCapabilities();
		$this->assertArrayHasKey('chorus', $capabilities);
		return $capabilities['chorus'];
	}

	/**
	 * Requirement: Endpoint address and capabilities (mcp-endpoint).
	 */
	public function testAdvertisesTheAbsoluteEndpointUrl(): void {
		$this->assertSame('https://cloud.example/index.php/apps/chorus/mcp', $this->capabilities()['endpoint']);
	}

	/**
	 * Requirement: Endpoint address and capabilities (mcp-endpoint).
	 */
	public function testAdvertisesTheSupportedProtocolVersions(): void {
		$this->assertSame(['2025-11-25', '2025-06-18', '2025-03-26'], $this->capabilities()['protocolVersions']);
	}

	/**
	 * Requirement: Contract version (provider-contract).
	 */
	public function testAdvertisesTheProviderContractVersion(): void {
		$this->assertSame(Contract::VERSION, $this->capabilities()['providerContract']);
		$this->assertSame('0.7.0', Contract::VERSION);
	}
}
