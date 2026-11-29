<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus;

use OCA\Chorus\Mcp\McpServer;
use OCA\Chorus\Provider\Contract;
use OCP\Capabilities\ICapability;
use OCP\IURLGenerator;

/**
 * Advertises the MCP endpoint and the provider contract version in the OCS capabilities, so that
 * clients and provider apps can check what this instance supports.
 */
class Capabilities implements ICapability {
	public function __construct(
		private IURLGenerator $urlGenerator,
	) {
	}

	/**
	 * @return array{chorus: array{endpoint: string, providerContract: string, protocolVersions: list<string>}}
	 */
	public function getCapabilities(): array {
		return [
			'chorus' => [
				'endpoint' => $this->urlGenerator->linkToRouteAbsolute('chorus.mcp.handle'),
				'providerContract' => Contract::VERSION,
				'protocolVersions' => McpServer::SUPPORTED_PROTOCOL_VERSIONS,
			],
		];
	}
}
