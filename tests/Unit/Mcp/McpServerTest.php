<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Mcp;

use OCA\Chorus\Grants\GrantResolver;
use OCA\Chorus\Log\ToolCallLog;
use OCA\Chorus\Mcp\McpServer;
use OCA\Chorus\Provider\ToolResult;
use OCA\Chorus\Tools\BundledProviders;
use OCA\Chorus\Tools\ToolRegistry;
use OCA\Chorus\Tools\UnknownToolException;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class McpServerTest extends TestCase {
	private ToolRegistry&MockObject $tools;
	private IUser&MockObject $user;
	private McpServer $server;

	protected function setUp(): void {
		$this->tools = $this->createMock(ToolRegistry::class);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppVersion')->willReturn('0.1.0');
		$this->user = $this->createMock(IUser::class);
		$this->server = new McpServer($this->tools, $appManager);
	}

	/** @param array<string, mixed> $params */
	private function request(string $method, array $params = [], int|string $id = 1): ?array {
		return $this->server->handle(['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params], $this->user);
	}

	public function testInitializeAnswersWithTheClientVersionWhenSupported(): void {
		$response = $this->request('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 't', 'version' => '1']]);

		$this->assertSame('2025-06-18', $response['result']['protocolVersion']);
		$this->assertSame(['tools' => ['listChanged' => false]], $response['result']['capabilities']);
		$this->assertSame('chorus', $response['result']['serverInfo']['name']);
		$this->assertSame('0.1.0', $response['result']['serverInfo']['version']);
		$this->assertStringContainsString('untrusted', $response['result']['instructions']);
	}

	public function testInitializeAnswersWithTheNewestVersionWhenTheClientVersionIsUnknown(): void {
		$response = $this->request('initialize', ['protocolVersion' => '2024-01-01']);

		$this->assertSame(McpServer::SUPPORTED_PROTOCOL_VERSIONS[0], $response['result']['protocolVersion']);
	}

	public function testInitializeAnswersTheStatelessRevisionWithTheNewestHandshakeVersion(): void {
		$response = $this->request('initialize', ['protocolVersion' => '2026-07-28']);

		$this->assertSame('2025-11-25', $response['result']['protocolVersion']);
	}

	public function testPingReturnsAnEmptyObject(): void {
		$response = $this->request('ping', [], 'abc');

		$this->assertSame('abc', $response['id']);
		$this->assertSame('{}', json_encode($response['result']));
	}

	public function testToolsList(): void {
		$this->tools->method('listTools')->willReturn([['name' => 'files_read']]);

		$this->assertSame(['tools' => [['name' => 'files_read']]], $this->request('tools/list')['result']);
	}

	public function testToolsCall(): void {
		$this->tools->expects($this->once())->method('callTool')
			->with('files_read', ['path' => '/a'], $this->user)
			->willReturn(ToolResult::text('content'));

		$response = $this->request('tools/call', ['name' => 'files_read', 'arguments' => ['path' => '/a']]);

		$this->assertSame([['type' => 'text', 'text' => 'content']], $response['result']['content']);
	}

	public function testToolsCallWithoutArgumentsPassesAnEmptyArray(): void {
		$this->tools->expects($this->once())->method('callTool')
			->with('files_list', [], $this->user)
			->willReturn(ToolResult::text('ok'));

		$this->request('tools/call', ['name' => 'files_list']);
	}

	public function testUnknownToolIsInvalidParams(): void {
		$this->tools->method('callTool')->willThrowException(new UnknownToolException('Unknown tool: nope'));

		$response = $this->request('tools/call', ['name' => 'nope']);

		$this->assertSame(-32602, $response['error']['code']);
		$this->assertSame('Unknown tool: nope', $response['error']['message']);
	}

	/** @return array<string, array{array<string, mixed>}> */
	public static function invalidToolCallParams(): array {
		return [
			'missing name' => [[]],
			'empty name' => [['name' => '']],
			'name not a string' => [['name' => 3]],
			'arguments is a list' => [['name' => 'x', 'arguments' => [1, 2]]],
			'arguments is a string' => [['name' => 'x', 'arguments' => 'a']],
		];
	}

	/** @param array<string, mixed> $params */
	#[DataProvider('invalidToolCallParams')]
	public function testInvalidToolCallParams(array $params): void {
		$this->tools->expects($this->never())->method('callTool');

		$this->assertSame(-32602, $this->request('tools/call', $params)['error']['code']);
	}

	/** Providers publish tools only: no resources and no prompts. */
	#[DataProvider('methodsNotServed')]
	public function testUnknownMethod(string $method): void {
		$response = $this->request($method, [], 7);

		$this->assertSame(-32601, $response['error']['code']);
		$this->assertSame('Method not found: ' . $method, $response['error']['message']);
		$this->assertSame(7, $response['id']);
	}

	/** @return iterable<string, array{string}> */
	public static function methodsNotServed(): iterable {
		foreach (['resources/list', 'resources/read', 'prompts/list', 'prompts/get'] as $method) {
			yield $method => [$method];
		}
	}

	public function testNotificationGetsNoResponse(): void {
		$this->assertNull($this->server->handle(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $this->user));
	}

	public function testClientResponseGetsNoResponse(): void {
		$this->assertNull($this->server->handle(['jsonrpc' => '2.0', 'id' => 5, 'result' => []], $this->user));
	}

	/** @return array<string, array{mixed}> */
	public static function invalidMessages(): array {
		return [
			'batch' => [[['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']]],
			'empty array' => [[]],
			'scalar' => ['ping'],
			'wrong version' => [['jsonrpc' => '1.0', 'id' => 1, 'method' => 'ping']],
			'method not a string' => [['jsonrpc' => '2.0', 'id' => 1, 'method' => 7]],
			'id is an object' => [['jsonrpc' => '2.0', 'id' => ['a' => 1], 'method' => 'ping']],
		];
	}

	#[DataProvider('invalidMessages')]
	public function testInvalidMessages(mixed $message): void {
		$this->assertSame(-32600, $this->server->handle($message, $this->user)['error']['code']);
	}

	public function testParamsMustBeAnObject(): void {
		$response = $this->server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping', 'params' => [1]], $this->user);

		$this->assertSame(-32602, $response['error']['code']);
	}

	// Specified in openspec/specs/provider-contract/spec.md, previously untested.

	/**
	 * Requirement: Registration through RegisterToolProvidersEvent, scenario "Methods that need no
	 * tools do not collect providers".
	 */
	#[DataProvider('methodsThatNeedNoTools')]
	public function testMethodsThatNeedNoToolsDoNotCollectProviders(string $method): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');
		$dispatcher->expects($this->never())->method('dispatch');
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppVersion')->willReturn('0.1.0');
		$registry = new ToolRegistry(
			$dispatcher,
			$this->createMock(ContainerInterface::class),
			$appManager,
			$this->createMock(LoggerInterface::class),
			$this->createMock(GrantResolver::class),
			new BundledProviders([]),
			$this->createMock(ToolCallLog::class),
		);
		$server = new McpServer($registry, $appManager);

		$response = $server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => []], $this->user);

		$this->assertArrayHasKey('result', $response);
	}

	/** @return array<string, array{string}> */
	public static function methodsThatNeedNoTools(): array {
		return [
			'initialize' => ['initialize'],
			'ping' => ['ping'],
		];
	}
}
