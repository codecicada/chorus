<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Tools;

use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Tools\BundledProviders;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * The hints of every bundled tool, so a change to the hint defaults cannot move a bundled tool
 * to another grant level or change what it publishes.
 */
class BundledHintsTest extends TestCase {
	/**
	 * [readOnly, destructive, idempotent, openWorld] per public tool name.
	 */
	private const HINTS = [
		'files_list' => [true, false, false, false],
		'files_read' => [true, false, false, false],
		'files_read_document' => [true, false, false, false],
		'files_view_image' => [true, false, false, false],
		'files_write' => [false, true, true, false],
		'files_create_folder' => [false, false, false, false],
		'files_delete' => [false, true, true, false],
		'files_move' => [false, true, false, false],
		'files_copy' => [false, true, false, false],
		'files_search' => [true, false, false, false],
		'files_trashbin_list' => [true, false, false, false],
		'files_trashbin_restore' => [false, false, false, false],
		'files_versions_list' => [true, false, false, false],
		'files_versions_restore' => [false, true, true, false],
		'calendar_list_calendars' => [true, false, false, false],
		'calendar_list_events' => [true, false, false, false],
		'calendar_create_event' => [false, false, false, false],
		'calendar_update_event' => [false, true, true, true],
		'calendar_delete_event' => [false, true, false, true],
		'calendar_list_tasks' => [true, false, false, false],
		'calendar_create_task' => [false, false, false, false],
		'calendar_update_task' => [false, true, true, true],
		'calendar_delete_task' => [false, true, false, true],
		'contacts_list_address_books' => [true, false, false, false],
		'contacts_search' => [true, false, false, false],
		'contacts_create_contact' => [false, false, false, false],
		'contacts_update_contact' => [false, true, true, false],
		'contacts_delete_contact' => [false, true, false, false],
		'notes_list' => [true, false, false, false],
		'notes_read' => [true, false, false, false],
		'notes_create' => [false, false, false, false],
		'notes_update' => [false, true, true, false],
		'notes_delete' => [false, true, false, false],
		'deck_list_boards' => [true, false, false, false],
		'deck_list_cards' => [true, false, false, false],
		'deck_create_card' => [false, false, false, false],
		'deck_update_card' => [false, true, true, false],
		'deck_move_card' => [false, false, false, false],
		'deck_delete_card' => [false, true, false, false],
		'deck_list_comments' => [true, false, false, false],
		'deck_add_comment' => [false, false, false, true],
		'deck_update_comment' => [false, true, true, true],
		'deck_delete_comment' => [false, true, false, false],
		'deck_assign_user' => [false, false, true, true],
		'deck_unassign_user' => [false, false, true, false],
		'deck_create_stack' => [false, false, false, false],
		'deck_update_stack' => [false, true, true, false],
		'deck_move_stack' => [false, false, false, false],
		'deck_delete_stack' => [false, true, false, false],
		'spreed_list_conversations' => [true, false, false, false],
		'spreed_list_messages' => [true, false, false, false],
		'spreed_send_message' => [false, false, false, true],
		'spreed_mark_as_read' => [false, false, true, false],
		'spreed_edit_message' => [false, true, true, true],
		'spreed_delete_message' => [false, true, false, true],
		'spreed_add_reaction' => [false, false, true, true],
		'spreed_remove_reaction' => [false, false, false, true],
		'spreed_create_conversation' => [false, false, false, true],
		'news_list_feeds' => [true, false, false, false],
		'news_list_items' => [true, false, false, false],
		'news_read_item' => [true, false, false, false],
		'news_mark_read' => [false, false, true, false],
		'news_mark_all_read' => [false, true, true, false],
		'news_mark_unread' => [false, false, true, false],
		'news_set_starred' => [false, false, true, false],
		'news_add_feed' => [false, false, false, true],
		'news_rename_feed' => [false, false, true, false],
		'news_move_feed' => [false, false, true, false],
		'news_delete_feed' => [false, true, false, false],
		'news_get_feed_filter' => [true, false, false, false],
		'news_set_feed_filter' => [false, true, true, false],
		'news_create_folder' => [false, false, false, false],
		'news_rename_folder' => [false, false, true, false],
		'news_delete_folder' => [false, true, false, false],
		'whiteboard_list' => [true, false, false, false],
		'whiteboard_read' => [true, false, false, false],
		'whiteboard_create' => [false, false, false, false],
		'whiteboard_add_elements' => [false, false, false, false],
		'collectives_list_collectives' => [true, false, false, false],
		'collectives_list_pages' => [true, false, false, false],
		'collectives_read_page' => [true, false, false, false],
		'collectives_create_page' => [false, false, false, true],
		'collectives_update_page' => [false, true, true, true],
		'tables_list_tables' => [true, false, false, false],
		'tables_list_columns' => [true, false, false, false],
		'tables_list_rows' => [true, false, false, false],
		'tables_create_row' => [false, false, false, false],
		'tables_update_row' => [false, true, true, false],
		'tables_delete_row' => [false, true, false, false],
		'files_sharing_list_shares' => [true, false, false, false],
		'files_sharing_share' => [false, true, false, true],
		'files_sharing_update_share' => [false, true, true, true],
		'files_sharing_unshare' => [false, true, false, false],
		'systemtags_list_tags' => [true, false, false, false],
		'systemtags_tag' => [false, false, false, false],
		'systemtags_untag' => [false, false, true, false],
		'chorus_search' => [true, false, false, false],
	];

	public function testBundledToolsKeepTheirHints(): void {
		$context = new ToolContext($this->createMock(IUser::class));
		$actual = [];
		foreach ((new BundledProviders())->all() as $appId => $class) {
			// getTools of a bundled provider only builds definitions, so it needs no dependencies.
			$provider = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
			$this->assertInstanceOf(IToolProvider::class, $provider);
			try {
				$tools = $provider->getTools($context);
			} catch (\Error $e) {
				$this->fail($class . '::getTools needs its dependencies; build it with mocks here: ' . $e->getMessage());
			}
			foreach ($tools as $tool) {
				$actual[$appId . '_' . $tool->name] = [$tool->readOnly, $tool->destructive, $tool->idempotent, $tool->openWorld];
			}
		}
		$this->assertSame(self::HINTS, $actual);
	}
}
