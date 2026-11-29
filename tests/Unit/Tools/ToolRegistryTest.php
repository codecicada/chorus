<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Tools;

use OCA\Chorus\Provider\RegisterToolProvidersEvent;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Tools\ToolRegistry;
use OCA\Chorus\Tools\UnknownToolException;
use OCP\App\IAppManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class ToolRegistryTest extends TestCase {
	private FakeProvider $provider;
	private IAppManager&MockObject $appManager;
	private LoggerInterface&MockObject $logger;
	private IUser&MockObject $user;
	/** @var array<string, string> app id => provider class */
	private array $registered = ['demo' => FakeProvider::class];
	/** @var array<string, bool> */
	private array $enabledApps = ['demo' => true];
	/** @var array<string, FakeProvider> provider class => instance, for tests with several providers */
	private array $providers = [];

	protected function setUp(): void {
		$this->provider = new FakeProvider();
		$this->provider->tools = [FakeProvider::echoTool()];
		$this->appManager = $this->createMock(IAppManager::class);
		$this->appManager->method('isEnabledForUser')
			->willReturnCallback(fn (string $appId): bool => $this->enabledApps[$appId] ?? false);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');
	}

	private function registry(): ToolRegistry {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (Event $event): void {
			$this->assertInstanceOf(RegisterToolProvidersEvent::class, $event);
			foreach ($this->registered as $appId => $class) {
				$event->register((string)$appId, $class);
			}
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $class): object => $this->providers[$class] ?? match ($class) {
			FakeProvider::class => $this->provider,
			default => new \stdClass(),
		});
		return new ToolRegistry($dispatcher, $container, $this->appManager, $this->logger);
	}

	public function testListsToolsWithAppPrefixAndAnnotations(): void {
		$tools = $this->registry()->listTools($this->user);

		$this->assertCount(1, $tools);
		$this->assertSame('demo_echo', $tools[0]['name']);
		$this->assertSame('object', $tools[0]['inputSchema']['type']);
		$this->assertSame([
			'title' => 'Echo',
			'readOnlyHint' => true,
			'destructiveHint' => false,
			'idempotentHint' => true,
			'openWorldHint' => false,
		], $tools[0]['annotations']);
	}

	public function testHidesToolsOfAppsTheUserHasNotEnabled(): void {
		$this->enabledApps = ['demo' => false];

		$this->assertSame([], $this->registry()->listTools($this->user));
	}

	public function testEmptyPropertiesEncodeAsAnObject(): void {
		$this->provider->tools = [new ToolDefinition('ping', 'Ping', 'No arguments.', ['type' => 'object'], readOnly: true)];

		$schema = $this->registry()->listTools($this->user)[0]['inputSchema'];

		$this->assertSame('{"type":"object","properties":{}}', json_encode($schema));
	}

	public function testDropsInvalidAndDuplicateToolNames(): void {
		$this->provider->tools = [
			FakeProvider::echoTool(),
			FakeProvider::echoTool(),
			new ToolDefinition('Bad Name', 'Bad', 'Bad.', ['type' => 'object']),
			'not a definition',
		];
		$this->logger->expects($this->exactly(3))->method('warning');

		$names = array_column($this->registry()->listTools($this->user), 'name');

		$this->assertSame(['demo_echo'], $names);
	}

	public function testDropsAToolWhosePublicNameIsLongerThan64Characters(): void {
		$appId = 'abcdefghijklmnopqrst';
		$this->registered = [$appId => FakeProvider::class];
		$this->enabledApps = [$appId => true];
		$this->provider->tools = [
			FakeProvider::echoTool(),
			new ToolDefinition(str_repeat('x', 44), 'Long', 'Long.', ['type' => 'object']),
		];
		$this->logger->expects($this->once())->method('warning');

		$names = array_column($this->registry()->listTools($this->user), 'name');

		$this->assertSame([$appId . '_echo'], $names);
	}

	public function testListsAToolWhosePublicNameIs64Characters(): void {
		$appId = 'abcdefghijklmnopqrst';
		$this->registered = [$appId => FakeProvider::class];
		$this->enabledApps = [$appId => true];
		$this->provider->tools = [new ToolDefinition(str_repeat('x', 43), 'Long', 'Long.', ['type' => 'object'])];
		$this->logger->expects($this->never())->method('warning');

		$names = array_column($this->registry()->listTools($this->user), 'name');

		$this->assertSame([$appId . '_' . str_repeat('x', 43)], $names);
		$this->assertSame(64, strlen($names[0]));
	}

	#[DataProvider('appIdsOutsideNextcloudsRule')]
	public function testIgnoresAProviderWhoseAppIdBreaksNextcloudsRule(string $appId): void {
		$this->registered = [$appId => FakeProvider::class];
		$this->enabledApps = [$appId => true];
		$this->logger->expects($this->atLeastOnce())->method('warning')
			->with('Ignoring tool provider with invalid app id {app}', ['app' => $appId]);
		$registry = $this->registry();

		$this->assertSame([], $registry->listTools($this->user));
		$this->expectException(UnknownToolException::class);
		$registry->callTool($appId . '_echo', ['text' => 'hi'], $this->user);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function appIdsOutsideNextcloudsRule(): array {
		return [
			'leading underscore' => ['_demo'],
			'trailing underscore' => ['demo_'],
			'leading number' => ['1demo'],
			'upper case and dash' => ['My-App'],
			'trailing newline' => ["demo\n"],
			'numeric' => ['123'],
		];
	}

	/**
	 * App `deck` with tool `board_list` and app `deck_board` with tool `list` both publish
	 * `deck_board_list`.
	 *
	 * @param list<string> $order app ids in registration order
	 */
	#[DataProvider('registrationOrders')]
	public function testDropsBothToolsWhenTwoAppsPublishTheSameName(array $order): void {
		$deck = new class extends FakeProvider {
		};
		$deck->tools = [new ToolDefinition('board_list', 'Board list', 'From app deck.', ['type' => 'object'])];
		$deckBoard = new class extends FakeProvider {
		};
		$deckBoard->tools = [new ToolDefinition('list', 'List', 'From app deck_board.', ['type' => 'object']), FakeProvider::echoTool()];
		$this->providers = [$deck::class => $deck, $deckBoard::class => $deckBoard];
		$classes = ['deck' => $deck::class, 'deck_board' => $deckBoard::class];
		$this->registered = [];
		foreach ($order as $appId) {
			$this->registered[$appId] = $classes[$appId];
		}
		$this->enabledApps = ['deck' => true, 'deck_board' => true];
		$this->logger->expects($this->atLeastOnce())->method('warning')
			->with('Ignoring tool {tool}: apps {apps} publish the same name', ['tool' => 'deck_board_list', 'apps' => 'deck, deck_board']);
		$registry = $this->registry();

		$names = array_column($registry->listTools($this->user), 'name');

		$this->assertSame(['deck_board_echo'], $names);
		try {
			$registry->callTool('deck_board_list', [], $this->user);
			$this->fail('deck_board_list must not be callable');
		} catch (UnknownToolException) {
		}
		$this->assertSame([], $deck->calls);
		$this->assertSame([], $deckBoard->calls);
	}

	public function testACollisionCountsOnlyAppsTheUserHasEnabled(): void {
		$deck = new class extends FakeProvider {
		};
		$deck->tools = [new ToolDefinition('board_list', 'Board list', 'From app deck.', ['type' => 'object'])];
		$deckBoard = new class extends FakeProvider {
		};
		$deckBoard->tools = [new ToolDefinition('list', 'List', 'From app deck_board.', ['type' => 'object'])];
		$this->providers = [$deck::class => $deck, $deckBoard::class => $deckBoard];
		$this->registered = ['deck' => $deck::class, 'deck_board' => $deckBoard::class];
		$this->enabledApps = ['deck' => true, 'deck_board' => false];
		$this->logger->expects($this->never())->method('warning');

		$tools = $this->registry()->listTools($this->user);

		$this->assertSame(['deck_board_list'], array_column($tools, 'name'));
		$this->assertSame('From app deck.', $tools[0]['description']);
	}

	/**
	 * @return array<string, array{list<string>}>
	 */
	public static function registrationOrders(): array {
		return [
			'deck first' => [['deck', 'deck_board']],
			'deck_board first' => [['deck_board', 'deck']],
		];
	}

	public function testDropsAToolNameWithATrailingNewline(): void {
		$this->provider->tools = [FakeProvider::echoTool(), new ToolDefinition("ping\n", 'Ping', 'Ping.', ['type' => 'object'])];
		$this->logger->expects($this->once())->method('warning');

		$names = array_column($this->registry()->listTools($this->user), 'name');

		$this->assertSame(['demo_echo'], $names);
	}

	public function testABrokenProviderDoesNotHideTheOthers(): void {
		$this->registered = ['broken' => 'Missing\\Provider', 'demo' => FakeProvider::class];
		$this->enabledApps = ['broken' => true, 'demo' => true];
		$this->logger->expects($this->once())->method('warning');

		$names = array_column($this->registry()->listTools($this->user), 'name');

		$this->assertSame(['demo_echo'], $names);
	}

	public function testAProviderThatFailsToListIsSkippedAndLogged(): void {
		$this->provider->listFailure = new \RuntimeException('boom');
		$this->logger->expects($this->once())->method('error');

		$this->assertSame([], $this->registry()->listTools($this->user));
	}

	public function testCallsTheProviderWithTheUnprefixedNameAndTheUser(): void {
		$result = $this->registry()->callTool('demo_echo', ['text' => 'hi'], $this->user);

		$this->assertSame('hi', $result->toArray()['content'][0]['text']);
		$this->assertSame([['name' => 'echo', 'arguments' => ['text' => 'hi'], 'user' => 'alice']], $this->provider->calls);
	}

	public function testMissingRequiredArgumentIsAToolError(): void {
		$result = $this->registry()->callTool('demo_echo', [], $this->user);

		$this->assertTrue($result->isError());
		$this->assertSame('Missing required argument: text', $result->toArray()['content'][0]['text']);
		$this->assertSame([], $this->provider->calls);
	}

	public function testInvalidArgumentMessageReachesTheClient(): void {
		$result = $this->registry()->callTool('demo_echo', ['text' => 42], $this->user);

		$this->assertTrue($result->isError());
		$this->assertSame('text must be a string', $result->toArray()['content'][0]['text']);
	}

	public function testUnexpectedFailureIsLoggedAndHiddenFromTheClient(): void {
		$this->provider->callFailure = new \RuntimeException('database password is hunter2');
		$this->logger->expects($this->once())->method('error');

		$result = $this->registry()->callTool('demo_echo', ['text' => 'hi'], $this->user);

		$this->assertTrue($result->isError());
		$this->assertStringNotContainsString('hunter2', $result->toArray()['content'][0]['text']);
	}

	public function testUnknownToolThrows(): void {
		$registry = $this->registry();

		$this->expectException(UnknownToolException::class);
		$registry->callTool('demo_missing', [], $this->user);
	}

	public function testToolOfADisabledAppCannotBeCalled(): void {
		$this->enabledApps = ['demo' => false];
		$registry = $this->registry();

		$this->expectException(UnknownToolException::class);
		$registry->callTool('demo_echo', ['text' => 'hi'], $this->user);
	}

	// Specified in openspec/specs/provider-contract/spec.md, previously untested.

	/**
	 * Requirement: App id check.
	 */
	public function testAProviderWithAnInvalidAppIdIsIgnoredAndLogged(): void {
		$this->registered = ['My-App' => FakeProvider::class];
		$this->enabledApps = ['My-App' => true];
		$this->logger->expects($this->atLeastOnce())->method('warning')
			->with($this->stringContains('invalid app id'), ['app' => 'My-App']);
		$registry = $this->registry();

		$this->assertSame([], $registry->listTools($this->user));
		try {
			$registry->callTool('My-App_echo', ['text' => 'hi'], $this->user);
			$this->fail('A tool of a provider with an invalid app id must not be callable');
		} catch (UnknownToolException) {
		}
		$this->assertSame([], $this->provider->calls);
	}

	/**
	 * Requirement: Hints map to MCP annotations, scenario "readOnly overrides destructive".
	 */
	public function testReadOnlyOverridesDestructive(): void {
		$this->provider->tools = [new ToolDefinition('peek', 'Peek', 'Reads.', ['type' => 'object'], readOnly: true, destructive: true)];

		$annotations = $this->registry()->listTools($this->user)[0]['annotations'];

		$this->assertTrue($annotations['readOnlyHint']);
		$this->assertFalse($annotations['destructiveHint']);
	}

	/**
	 * Requirement: Hints map to MCP annotations, scenario "A destructive, idempotent tool".
	 */
	public function testDestructiveIdempotentToolHints(): void {
		$this->provider->tools = [new ToolDefinition('wipe', 'Wipe', 'Wipes.', ['type' => 'object'], destructive: true, idempotent: true)];

		$annotations = $this->registry()->listTools($this->user)[0]['annotations'];

		$this->assertFalse($annotations['readOnlyHint']);
		$this->assertTrue($annotations['destructiveHint']);
		$this->assertTrue($annotations['idempotentHint']);
	}
}
