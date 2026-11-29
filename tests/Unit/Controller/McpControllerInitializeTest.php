<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Controller;

use OCA\Chorus\Controller\McpController;
use OCA\Chorus\Mcp\McpServer;
use OCA\Chorus\Tools\ToolRegistry;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\ITrustedDomainHelper;
use PHPUnit\Framework\TestCase;

/**
 * How McpController::handle() orders the Origin, MCP-Protocol-Version and body checks,
 * and the initialize exemption from the version header.
 */
class McpControllerInitializeTest extends TestCase {
	private const INITIALIZE = '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"t","version":"1"}}}';
	private const PING = '{"jsonrpc":"2.0","id":2,"method":"ping"}';

	/** @param array<string, string> $headers */
	private function handle(array $headers, string $body): Response {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => $headers[$name] ?? '');

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($this->createMock(IUser::class));

		$trustedDomainHelper = $this->createMock(ITrustedDomainHelper::class);
		$trustedDomainHelper->method('isTrustedUrl')->willReturnCallback(static fn (string $url): bool => $url === 'http://localhost');

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppVersion')->willReturn('0.1.0');
		$server = new McpServer($this->createMock(ToolRegistry::class), $appManager);

		$controller = new McpController($request, $server, $userSession, $trustedDomainHelper);

		// The controller reads the body from php://input; serve it from memory for the call.
		PhpInputStream::$body = $body;
		stream_wrapper_unregister('php');
		stream_wrapper_register('php', PhpInputStream::class);
		try {
			return $controller->handle();
		} finally {
			stream_wrapper_restore('php');
		}
	}

	/** @return array<string, mixed> */
	private function data(Response $response): array {
		$this->assertInstanceOf(JSONResponse::class, $response);
		return $response->getData();
	}

	public function testInitializeIgnoresAnUnsupportedVersionHeaderAndNegotiates(): void {
		$response = $this->handle(['MCP-Protocol-Version' => '2024-11-05'], self::INITIALIZE);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('2025-11-25', $this->data($response)['result']['protocolVersion']);
	}

	public function testOtherMethodsStillRefuseAnUnsupportedVersionHeader(): void {
		$response = $this->handle(['MCP-Protocol-Version' => '2024-11-05'], self::PING);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(
			['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Unsupported MCP-Protocol-Version: 2024-11-05']],
			$this->data($response),
		);
	}

	public function testAnInitializeNotificationDoesNotSkipTheVersionHeaderCheck(): void {
		$response = $this->handle(['MCP-Protocol-Version' => '2024-11-05'], '{"jsonrpc":"2.0","method":"initialize"}');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(-32600, $this->data($response)['error']['code']);
	}

	public function testASupportedVersionHeaderPasses(): void {
		$response = $this->handle(['MCP-Protocol-Version' => '2025-06-18'], self::PING);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(2, $this->data($response)['id']);
	}

	public function testTheOriginCheckRunsBeforeTheInitializeExemption(): void {
		$response = $this->handle(['Origin' => 'https://evil.example', 'MCP-Protocol-Version' => '2024-11-05'], self::INITIALIZE);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('Origin not allowed', $this->data($response)['error']['message']);
	}

	public function testABodyThatIsNotJsonIsAParseError(): void {
		$response = $this->handle([], '{not json');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(-32700, $this->data($response)['error']['code']);
	}

	public function testABodyThatIsNotJsonIsAParseErrorWhateverTheVersionHeader(): void {
		$response = $this->handle(['MCP-Protocol-Version' => '2024-11-05'], '{not json');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(-32700, $this->data($response)['error']['code']);
	}
}

/**
 * Stand-in for the php:// stream wrapper that serves php://input from memory.
 */
class PhpInputStream {
	public static string $body = '';
	/** @var resource|null */
	public $context;
	private int $position = 0;

	public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
		$this->position = 0;
		return $path === 'php://input';
	}

	public function stream_read(int $count): string {
		$chunk = substr(self::$body, $this->position, $count);
		$this->position += strlen($chunk);
		return $chunk;
	}

	public function stream_eof(): bool {
		return $this->position >= strlen(self::$body);
	}

	/** @return array<string, int> */
	public function stream_stat(): array {
		return ['size' => strlen(self::$body)];
	}
}
