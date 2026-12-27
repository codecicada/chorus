<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Tools;

use OCA\Chorus\Grants\GrantResolver;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCA\Chorus\Tests\Unit\Log\BuildsToolCallLog;
use OCA\Chorus\Tools\BundledProviders;
use OCA\Chorus\Tools\ToolRegistry;
use OCA\Chorus\Tools\UnknownToolException;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * What the log keeps of every bundled tool's arguments (spec: security-model, "Logged arguments of
 * bundled tools").
 *
 * The map below is a second opinion on the providers' own lists. The marker goes through every
 * argument the map does not name, so a provider that names one more is caught by what ends up in the
 * log, not only by the comparison.
 */
class BundledLoggedArgumentsTest extends TestCase {
	use BuildsToolCallLog;

	private const MARKER = 'MARKER-7f3a9';
	/** For integers, which cannot hold the marker. */
	private const NUMBER = 987654321;

	private const LOGGED = [
		'files_list' => ['path'],
		'files_read' => ['path'],
		'files_read_document' => ['path'],
		'files_view_image' => ['path'],
		'files_write' => ['path'],
		'files_create_folder' => ['path'],
		'files_delete' => ['path'],
		'files_move' => ['from', 'to'],
		'files_copy' => ['from', 'to'],
		'files_search' => ['path'],
		'files_trashbin_list' => [],
		'files_trashbin_restore' => ['id'],
		'files_versions_list' => ['path'],
		'files_versions_restore' => ['path', 'revision'],
		'calendar_list_calendars' => [],
		'calendar_list_events' => ['calendar'],
		'calendar_create_event' => ['calendar'],
		'calendar_update_event' => ['calendar', 'id'],
		'calendar_delete_event' => ['calendar', 'id'],
		'calendar_list_tasks' => ['calendar'],
		'calendar_create_task' => ['calendar'],
		'calendar_update_task' => ['calendar', 'id'],
		'calendar_delete_task' => ['calendar', 'id'],
		'contacts_list_address_books' => [],
		'contacts_search' => ['addressBook'],
		'contacts_create_contact' => ['addressBook'],
		'contacts_update_contact' => ['addressBook', 'id'],
		'contacts_delete_contact' => ['addressBook', 'id'],
		'notes_list' => [],
		'notes_read' => ['id'],
		'notes_create' => [],
		'notes_update' => ['id'],
		'notes_delete' => ['id'],
		'deck_list_boards' => [],
		'deck_list_cards' => ['boardId', 'stackId'],
		'deck_create_card' => ['stackId'],
		'deck_update_card' => ['id'],
		'deck_move_card' => ['id', 'stackId'],
		'deck_delete_card' => ['id'],
		'deck_list_comments' => ['cardId'],
		'deck_add_comment' => ['cardId', 'replyTo'],
		'deck_update_comment' => ['cardId', 'commentId'],
		'deck_delete_comment' => ['cardId', 'commentId'],
		'deck_assign_user' => ['cardId', 'userId'],
		'deck_unassign_user' => ['cardId', 'userId'],
		'deck_create_stack' => ['boardId'],
		'deck_update_stack' => ['id'],
		'deck_move_stack' => ['id'],
		'deck_delete_stack' => ['id'],
		'spreed_list_conversations' => [],
		'spreed_list_messages' => [],
		'spreed_send_message' => ['replyTo'],
		'spreed_mark_as_read' => [],
		'spreed_edit_message' => ['messageId'],
		'spreed_delete_message' => ['messageId'],
		'spreed_add_reaction' => ['messageId'],
		'spreed_remove_reaction' => ['messageId'],
		'spreed_create_conversation' => ['type', 'participants'],
		'news_list_feeds' => [],
		'news_list_items' => ['feedId', 'folderId'],
		'news_read_item' => ['id'],
		'news_mark_read' => ['itemIds'],
		'news_mark_all_read' => ['feedId', 'folderId', 'all'],
		'news_mark_unread' => ['itemIds'],
		'news_set_starred' => ['itemIds'],
		'news_add_feed' => ['folderId'],
		'news_rename_feed' => ['feedId'],
		'news_move_feed' => ['feedId', 'folderId'],
		'news_delete_feed' => ['feedId'],
		'news_get_feed_filter' => ['feedId'],
		'news_set_feed_filter' => ['feedId'],
		'news_create_folder' => [],
		'news_rename_folder' => ['folderId'],
		'news_delete_folder' => ['folderId'],
		'whiteboard_list' => [],
		'whiteboard_read' => ['path'],
		'whiteboard_create' => ['path'],
		'whiteboard_add_elements' => ['path'],
		'collectives_list_collectives' => [],
		'collectives_list_pages' => ['collectiveId'],
		'collectives_read_page' => ['collectiveId', 'pageId'],
		'collectives_create_page' => ['collectiveId', 'parentId'],
		'collectives_update_page' => ['collectiveId', 'pageId'],
		'tables_list_tables' => [],
		'tables_list_columns' => ['tableId', 'viewId'],
		'tables_list_rows' => ['tableId', 'viewId'],
		'tables_create_row' => ['tableId', 'viewId'],
		'tables_update_row' => ['tableId', 'viewId', 'rowId'],
		'tables_delete_row' => ['tableId', 'viewId', 'rowId'],
		'files_sharing_list_shares' => ['path'],
		'files_sharing_share' => ['path', 'shareType', 'shareWith'],
		'files_sharing_update_share' => ['id'],
		'files_sharing_unshare' => ['id'],
		'systemtags_list_tags' => ['path'],
		'systemtags_tag' => ['path'],
		'systemtags_untag' => ['path'],
		'chorus_search' => [],
	];

	/** @var array<string, list<ToolDefinition>> provider class => its tools, for a test that changes one */
	private array $replaced = [];

	/**
	 * @return array<string, array{class: string, tools: list<ToolDefinition>}> by app id
	 */
	private function bundled(): array {
		$context = new ToolContext($this->createMock(IUser::class));
		$bundled = [];
		foreach ((new BundledProviders())->all() as $appId => $class) {
			// getTools of a bundled provider only builds definitions, so it needs no dependencies.
			$bundled[$appId] = ['class' => $class, 'tools' => $this->replaced[$class] ?? (new \ReflectionClass($class))->newInstanceWithoutConstructor()->getTools($context)];
		}
		return $bundled;
	}

	/**
	 * Chorus with the real definitions of the bundled tools, each run by $run instead of its app.
	 *
	 * @param \Closure(): ToolResult $run
	 */
	private function registry(\Closure $run): ToolRegistry {
		$providers = [];
		foreach ($this->bundled() as ['class' => $class, 'tools' => $tools]) {
			$providers[$class] = new class($tools, $run) implements IToolProvider {
				/** @param list<ToolDefinition> $tools */
				public function __construct(
					private array $tools,
					private \Closure $run,
				) {
				}

				public function getTools(ToolContext $context): array {
					return $this->tools;
				}

				public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
					return ($this->run)();
				}
			};
		}
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $class): object => $providers[$class]);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn(true);
		$grants = $this->createMock(GrantResolver::class);
		$grants->method('effective')->willReturn(Level::Delete);
		return new ToolRegistry($this->createMock(IEventDispatcher::class), $container, $apps, $this->createMock(LoggerInterface::class), $grants, new BundledProviders(), $this->toolCallLog());
	}

	private function alice(): IUser {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		return $alice;
	}

	/**
	 * A value the schema accepts, with the marker wherever it can hold one.
	 *
	 * @param array<string, mixed> $schema
	 */
	private static function marked(array $schema): mixed {
		if (isset($schema['enum'])) {
			return $schema['enum'][0];
		}
		return match (((array)($schema['type'] ?? 'string'))[0]) {
			'string' => self::MARKER,
			'integer', 'number' => min(self::NUMBER, $schema['maximum'] ?? self::NUMBER),
			'boolean' => true,
			'array' => array_fill(0, max(1, $schema['minItems'] ?? 1), self::marked($schema['items'] ?? [])),
			'object' => array_map(self::marked(...), $schema['properties'] ?? []) + (($schema['additionalProperties'] ?? true) === false ? [] : [self::MARKER => self::MARKER]),
		};
	}

	/**
	 * A harmless value for an argument that may be logged.
	 *
	 * @param array<string, mixed> $schema
	 */
	private static function harmless(array $schema): mixed {
		if (isset($schema['enum'])) {
			return $schema['enum'][0];
		}
		return match (((array)$schema['type'])[0]) {
			'string' => 'kept',
			'integer' => 7,
			'boolean' => true,
			'array' => [self::harmless($schema['items'])],
		};
	}

	/**
	 * Calls every bundled tool with the marker in each argument that must not be logged.
	 *
	 * @param \Closure(): ToolResult $run
	 */
	private function callAll(\Closure $run): void {
		$registry = $this->registry($run);
		$alice = $this->alice();
		foreach ($this->bundled() as $appId => ['tools' => $tools]) {
			foreach ($tools as $tool) {
				$name = $appId . '_' . $tool->name;
				$arguments = ($tool->inputSchema['additionalProperties'] ?? true) === false ? [] : ['notInTheSchema' => self::MARKER];
				foreach ($tool->inputSchema['properties'] ?? [] as $argument => $schema) {
					$arguments[$argument] = in_array($argument, self::LOGGED[$name], true) ? self::harmless($schema) : self::marked($schema);
				}
				$registry->callTool($name, $arguments, $alice);
			}
		}
	}

	private function everythingKept(): string {
		$audited = array_map(static fn (CriticalActionPerformedEvent $event): array => [$event->getLogMessage(), $event->getParameters()], $this->audited);
		return json_encode([$this->calls->rows, $audited], JSON_THROW_ON_ERROR);
	}

	public function testBundledToolsLogTheseArguments(): void {
		$actual = [];
		foreach ($this->bundled() as $appId => ['tools' => $tools]) {
			foreach ($tools as $tool) {
				$actual[$appId . '_' . $tool->name] = $tool->loggedArguments;
			}
		}
		$this->assertSame(self::LOGGED, $actual);
	}

	/** @return iterable<string, array{\Closure(): ToolResult, string}> */
	public static function endings(): iterable {
		yield 'a result' => [static fn (): ToolResult => ToolResult::data(['content' => self::MARKER]), 'ok'];
		yield 'an error result' => [static fn (): ToolResult => ToolResult::error('Not found: ' . self::MARKER), 'error'];
		yield 'a refused argument' => [static fn (): ToolResult => throw new InvalidToolArgumentException('Bad: ' . self::MARKER), 'invalid'];
		yield 'an exception' => [static fn (): ToolResult => throw new \RuntimeException('Broken: ' . self::MARKER), 'failed'];
	}

	#[DataProvider('endings')]
	public function testNothingElseIsKept(\Closure $run, string $outcome): void {
		$this->callAll($run);

		$this->assertSame(array_keys(self::LOGGED), array_column($this->calls->rows, 'tool'));
		$this->assertSame([$outcome], array_values(array_unique(array_column($this->calls->rows, 'outcome'))));
		$this->assertNotSame([], $this->audited);
		$this->assertStringNotContainsString(self::MARKER, $this->everythingKept());
		$this->assertStringNotContainsString((string)self::NUMBER, $this->everythingKept());
		foreach ($this->calls->rows as $row) {
			$expected = $outcome === 'invalid' ? [] : self::LOGGED[$row['tool']];
			$this->assertSame($expected, array_keys($row['target'] ?? []), $row['tool']);
		}
	}

	/**
	 * The test above must be able to fail: name one more argument, and the marker shows.
	 */
	public function testAnArgumentNamedByMistakeShows(): void {
		$context = new ToolContext($this->createMock(IUser::class));
		foreach ((new BundledProviders())->all() as $class) {
			$tools = (new \ReflectionClass($class))->newInstanceWithoutConstructor()->getTools($context);
			foreach ($tools as $i => $tool) {
				foreach (array_diff(array_keys($tool->inputSchema['properties'] ?? []), $tool->loggedArguments) as $argument) {
					$schema = $tool->inputSchema['properties'][$argument];
					$holdsText = ($schema['type'] ?? null) === 'string' || ($schema['items']['type'] ?? null) === 'string';
					if (!$holdsText || isset($schema['enum']) || isset($schema['items']['enum'])) {
						continue;
					}
					$changed = $tools;
					$changed[$i] = new ToolDefinition($tool->name, $tool->title, $tool->description, $tool->inputSchema, $tool->readOnly, loggedArguments: [...$tool->loggedArguments, $argument]);
					$this->replaced = [$class => $changed];
					$this->calls = null;
					$this->callAll(static fn (): ToolResult => ToolResult::text('done'));
					$this->assertStringContainsString(self::MARKER, $this->everythingKept(), $class . ' ' . $tool->name . ' ' . $argument);
					// One argument of each provider is enough.
					continue 3;
				}
			}
		}
	}

	/**
	 * Arguments of the wrong type can carry content under a harmless name.
	 */
	public function testInvalidArgumentsAreNotKept(): void {
		$registry = $this->registry(static fn (): ToolResult => ToolResult::text('must not run'));
		$tried = 0;
		foreach ($this->bundled() as $appId => ['tools' => $tools]) {
			foreach ($tools as $tool) {
				$properties = array_keys($tool->inputSchema['properties'] ?? []);
				if ($properties !== []) {
					// An object with a list inside fits none of the types bundled tools use for these arguments.
					$registry->callTool($appId . '_' . $tool->name, array_fill_keys($properties, [[self::MARKER]]), $this->alice());
					$tried++;
				}
			}
		}
		$this->assertGreaterThan(80, $tried);
		$this->assertSame(['invalid'], array_values(array_unique(array_column($this->calls->rows, 'outcome'))));
		$this->assertSame([null], array_values(array_unique(array_column($this->calls->rows, 'target'))));
		$this->assertSame([], $this->audited, 'no tool ran');
	}

	public function testTheNameOfAnUnknownToolIsNotKept(): void {
		try {
			$this->registry(static fn (): ToolResult => ToolResult::text(''))->callTool('files_' . self::MARKER, ['path' => self::MARKER], $this->alice());
			$this->fail('the tool does not exist');
		} catch (UnknownToolException) {
		}
		$this->assertSame(['(unknown)', null, 'unknown'], [$this->calls->rows[0]['tool'], $this->calls->rows[0]['target'], $this->calls->rows[0]['outcome']]);
		$this->assertStringNotContainsString(self::MARKER, $this->everythingKept());
	}
}
