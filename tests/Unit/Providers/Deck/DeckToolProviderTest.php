<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Deck;

use DateTimeImmutable;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\Deck\DeckToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCA\Deck\Db\Card;
use OCA\Deck\Db\Stack;
use OCA\Deck\BadRequestException;
use OCA\Deck\NoPermissionException;
use OCA\Deck\NotFoundException;
use OCA\Deck\Service\AssignmentService;
use OCA\Deck\Service\BoardService;
use OCA\Deck\Service\CardService;
use OCA\Deck\Service\CommentService;
use OCA\Deck\Service\StackService;
use OCA\Deck\StatusException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\DataResponse;
use OCP\IDateTimeZone;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DeckToolProviderTest extends TestCase {
	private BoardService&MockObject $boards;
	private StackService&MockObject $stacks;
	private CardService&MockObject $cards;
	private CommentService&MockObject $comments;
	private AssignmentService&MockObject $assignments;
	private DeckToolProvider $provider;
	private ToolContext $context;
	private string $userZone = 'UTC';

	protected function setUp(): void {
		$this->boards = $this->createMock(BoardService::class);
		$this->stacks = $this->createMock(StackService::class);
		$this->cards = $this->createMock(CardService::class);
		$this->comments = $this->createMock(CommentService::class);
		$this->assignments = $this->createMock(AssignmentService::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturnCallback(fn ($timestamp, ?string $userId): \DateTimeZone => new \DateTimeZone($userId === 'alice' ? $this->userZone : 'UTC'));
		$this->provider = new DeckToolProvider($this->boards, $this->stacks, $this->cards, $zone, $this->comments, $this->assignments);
	}

	/**
	 * @param array<string, mixed> $json
	 */
	private function json(array $json): \JsonSerializable {
		return new class($json) implements \JsonSerializable {
			/** @param array<string, mixed> $json */
			public function __construct(private array $json) {
			}

			public function jsonSerialize(): array {
				return $this->json;
			}
		};
	}

	private function card(int $id, string $title, int $stackId = 10, ?string $description = null, ?string $duedate = null, ?string $done = null, bool $archived = false, array $labels = [], ?string $startdate = null, ?string $color = null, array $assigned = [], int $created = 1795165200, int $modified = 1795165200): Card&MockObject {
		$card = $this->createMock(Card::class);
		$card->method('getId')->willReturn($id);
		$card->method('getTitle')->willReturn($title);
		$card->method('getStackId')->willReturn($stackId);
		$card->method('getType')->willReturn('plain');
		$card->method('getOwner')->willReturn('alice');
		$card->method('getDescription')->willReturn($description);
		$card->method('getOrder')->willReturn(3);
		$card->method('getDuedate')->willReturn($duedate === null ? null : new DateTimeImmutable($duedate));
		$card->method('getStartdate')->willReturn($startdate === null ? null : new DateTimeImmutable($startdate));
		$card->method('getColor')->willReturn($color);
		$card->method('getDone')->willReturn($done === null ? null : new DateTimeImmutable($done));
		$card->method('getArchived')->willReturn($archived);
		$card->method('getCreatedAt')->willReturn($created);
		$card->method('getLastModified')->willReturn($modified);
		// As Deck serializes them: an assignment with its participant, type 0 a user, 1 a group.
		$assignedUsers = array_map(fn (array $a): \JsonSerializable => $this->json(['participant' => $this->json(['uid' => $a[0], 'displayname' => ucfirst($a[0]), 'type' => $a[1]]), 'cardId' => $id, 'type' => $a[1]]), $assigned);
		$card->method('jsonSerialize')->willReturn(['id' => $id, 'labels' => array_map(fn (string $t): \JsonSerializable => $this->json(['title' => $t]), $labels), 'assignedUsers' => $assignedUsers]);
		return $card;
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return array<string, mixed>
	 */
	private function call(string $tool, array $arguments = []): array {
		return $this->provider->callTool($tool, $arguments, $this->context)->toArray();
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function assertRefused(string $message, string $tool, array $arguments): void {
		try {
			$result = $this->call($tool, $arguments);
			$this->assertTrue($result['isError'] ?? false, 'expected a refusal');
			$this->assertSame($message, $result['content'][0]['text']);
		} catch (InvalidToolArgumentException $e) {
			$this->assertSame($message, $e->getMessage());
		}
	}

	public function testEverySchemaIsOneChorusCanEnforce(): void {
		$validator = new SchemaValidator();
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertNull($validator->check($tool->inputSchema), $tool->name);
		}
	}

	public function testPublishesSixToolsWithHonestHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive];
		}
		$this->assertSame([
			'list_boards' => [true, false],
			'list_cards' => [true, false],
			'create_card' => [false, false],
			'update_card' => [false, true],
			'move_card' => [false, false],
			'delete_card' => [false, true],
			'list_comments' => [true, false],
			'add_comment' => [false, false],
			'update_comment' => [false, true],
			'delete_comment' => [false, true],
			'assign_user' => [false, false],
			'unassign_user' => [false, false],
			'create_stack' => [false, false],
			'update_stack' => [false, true],
			'move_stack' => [false, false],
			'delete_stack' => [false, true],
		], $hints);
	}

	public function testAWriteGrantAllowsListingCreatingAndMoving(): void {
		$allowed = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if (Level::Write->allows(Level::forTool($tool))) {
				$allowed[] = $tool->name;
			}
		}
		$this->assertSame(['list_boards', 'list_cards', 'create_card', 'move_card', 'list_comments', 'add_comment', 'assign_user', 'unassign_user', 'create_stack', 'move_stack'], $allowed);
	}

	public function testListBoardsSkipsDeletedBoards(): void {
		$this->boards->method('findAll')->willReturn([
			$this->json(['id' => 1, 'title' => 'Plans', 'color' => '0082c9', 'archived' => false, 'deletedAt' => 0]),
			$this->json(['id' => 2, 'title' => 'Gone', 'color' => 'ff0000', 'archived' => false, 'deletedAt' => 1764600000]),
		]);
		$this->assertSame(['items' => [['id' => 1, 'title' => 'Plans', 'color' => '0082c9', 'archived' => false]]], $this->call('list_boards')['structuredContent']);
	}

	public function testListCardsByStack(): void {
		$this->stacks->method('findAll')->with(1)->willReturn([
			$this->json(['id' => 11, 'title' => 'Done', 'order' => 1, 'cards' => []]),
			$this->json(['id' => 10, 'title' => 'To do', 'order' => 0, 'cards' => [
				$this->card(5, 'Write spec', description: 'draft', duedate: '2026-12-10T00:00:00+00:00', labels: ['Work']),
				$this->card(6, 'Old', archived: true),
			]]),
		]);
		$items = $this->call('list_cards', ['boardId' => 1])['structuredContent']['items'];
		$this->assertSame(['To do', 'Done'], array_column($items, 'title'));
		$this->assertSame([[
			'id' => 5, 'stackId' => 10, 'title' => 'Write spec', 'description' => 'draft',
			'duedate' => '2026-12-10T00:00:00+00:00', 'done' => false, 'archived' => false, 'labels' => ['Work'], 'assignedUsers' => [],
			'created' => '2026-11-20T09:00:00+00:00', 'lastModified' => '2026-11-20T09:00:00+00:00', 'doneAt' => null,
		]], $items[0]['cards']);
		$this->assertSame([], $items[1]['cards']);
		$this->assertFalse($this->call('list_cards', ['boardId' => 1])['structuredContent']['truncated']);
	}

	public function testListCardsOfOneStack(): void {
		$this->stacks->method('findAll')->with(1)->willReturn([
			$this->json(['id' => 10, 'title' => 'To do', 'order' => 0, 'cards' => [$this->card(5, 'Write spec')]]),
			$this->json(['id' => 11, 'title' => 'Done', 'order' => 1, 'cards' => [$this->card(6, 'Shipped', stackId: 11)]]),
		]);
		$result = $this->call('list_cards', ['boardId' => 1, 'stackId' => 11])['structuredContent'];
		$this->assertSame(['Done'], array_column($result['items'], 'title'));
		$this->assertSame([6], array_column($result['items'][0]['cards'], 'id'));
		$this->assertFalse($result['truncated']);
	}

	public function testListCardsRefusesAStackNotOnTheBoard(): void {
		$this->stacks->method('findAll')->with(1)->willReturn([$this->json(['id' => 10, 'title' => 'To do', 'order' => 0, 'cards' => []])]);
		$this->assertRefused('Not found: stack 999999', 'list_cards', ['boardId' => 1, 'stackId' => 999999]);
	}

	public function testListCardsStopsAt500Cards(): void {
		$cards = fn (int $stackId, int $from, int $count): array => array_map(fn (int $id): Card => $this->card($id, 'Card ' . $id, $stackId), range($from, $from + $count - 1));
		$this->stacks->method('findAll')->with(1)->willReturn([
			$this->json(['id' => 10, 'title' => 'A', 'order' => 0, 'cards' => $cards(10, 1, 400)]),
			$this->json(['id' => 11, 'title' => 'B', 'order' => 1, 'cards' => $cards(11, 1001, 200)]),
			$this->json(['id' => 12, 'title' => 'C', 'order' => 2, 'cards' => $cards(12, 2001, 5)]),
		]);
		$result = $this->call('list_cards', ['boardId' => 1])['structuredContent'];
		$this->assertSame(['A', 'B', 'C'], array_column($result['items'], 'title'));
		$this->assertSame([400, 100, 0], array_map(static fn (array $stack): int => count($stack['cards']), $result['items']));
		$this->assertSame(range(1001, 1100), array_column($result['items'][1]['cards'], 'id'));
		$this->assertTrue($result['truncated']);
	}

	public function testListCardsCutsLongDescriptions(): void {
		$this->stacks->method('findAll')->with(1)->willReturn([
			$this->json(['id' => 10, 'title' => 'To do', 'order' => 0, 'cards' => [$this->card(5, 'Long', description: str_repeat('é', 10050))]]),
		]);
		$result = $this->call('list_cards', ['boardId' => 1])['structuredContent'];
		$this->assertSame(str_repeat('é', 10000), $result['items'][0]['cards'][0]['description']);
		$this->assertTrue($result['truncated']);
	}

	public function testListCardsMapsDeckRefusals(): void {
		$this->stacks->method('findAll')->willReturnCallback(fn (int $id): array => throw ($id === 404 ? new DoesNotExistException('x') : new NoPermissionException('x')));
		$this->assertRefused('Not found: board 404', 'list_cards', ['boardId' => 404]);
		$this->assertRefused('Not permitted: board 7', 'list_cards', ['boardId' => 7]);
	}

	public function testCreateCard(): void {
		$card = $this->card(5, 'Write spec', duedate: '2026-12-10T00:00:00+00:00');
		$this->cards->expects($this->once())->method('create')
			->with('Write spec', 10, 'plain', 0, 'alice', 'draft', $this->callback(static fn (string $d): bool => str_starts_with($d, '2026-12-10')))
			->willReturn($card);
		$this->cards->method('find')->with(5)->willReturn($card);
		$result = $this->call('create_card', ['stackId' => 10, 'title' => 'Write spec', 'description' => 'draft', 'duedate' => '2026-12-10'])['structuredContent'];
		$this->assertSame([5, 'Write spec'], [$result['id'], $result['title']]);
	}

	public function testADateOnlyDuedateIsMidnightInTheUserZone(): void {
		$this->userZone = 'America/New_York';
		$card = $this->card(5, 'x', duedate: '2030-01-10T05:00:00+00:00');
		$this->cards->expects($this->once())->method('create')
			->with('x', 10, 'plain', 0, 'alice', '', '2030-01-10T05:00:00+00:00')->willReturn($card);
		$this->cards->method('find')->willReturn($card);
		$this->assertSame('2030-01-10T00:00:00-05:00', $this->call('create_card', ['stackId' => 10, 'title' => 'x', 'duedate' => '2030-01-10'])['structuredContent']['duedate']);
	}

	public function testADuedateWithoutAnOffsetIsReadInTheUserZone(): void {
		$this->userZone = 'America/New_York';
		$card = $this->card(5, 'x');
		$this->cards->expects($this->exactly(2))->method('create')
			->with('x', 10, 'plain', 0, 'alice', '', $this->logicalOr('2030-01-10T22:00:00+00:00', '2030-01-10T16:00:00+00:00'))->willReturn($card);
		$this->cards->method('find')->willReturn($card);
		$this->call('create_card', ['stackId' => 10, 'title' => 'x', 'duedate' => '2030-01-10T17:00']);
		$this->call('create_card', ['stackId' => 10, 'title' => 'x', 'duedate' => '2030-01-10T17:00:00+01:00']);
	}

	public function testDuedatesComeBackInTheUserZone(): void {
		$this->userZone = 'America/New_York';
		$this->stacks->method('findAll')->willReturn([
			$this->json(['id' => 10, 'title' => 'To do', 'order' => 0, 'cards' => [$this->card(5, 'x', duedate: '2030-01-10T17:00:00+00:00')]]),
		]);
		$this->assertSame('2030-01-10T12:00:00-05:00', $this->call('list_cards', ['boardId' => 1])['structuredContent']['items'][0]['cards'][0]['duedate']);
	}

	public function testCardDates(): void {
		$this->userZone = 'America/Toronto';
		$this->stacks->method('findAll')->willReturn([
			$this->json(['id' => 10, 'title' => 'Done', 'order' => 0, 'cards' => [
				$this->card(5, 'x', done: '2026-12-03T15:00:00+00:00', created: 1796137200, modified: 1796223600),
			]]),
		]);
		$card = $this->call('list_cards', ['boardId' => 1])['structuredContent']['items'][0]['cards'][0];
		$this->assertSame('2026-12-01T10:00:00-05:00', $card['created']);
		$this->assertSame('2026-12-02T10:00:00-05:00', $card['lastModified']);
		$this->assertSame('2026-12-03T10:00:00-05:00', $card['doneAt']);
		$this->assertTrue($card['done']);
	}

	public function testACardNotDone(): void {
		$this->stacks->method('findAll')->willReturn([
			$this->json(['id' => 10, 'title' => 'To do', 'order' => 0, 'cards' => [$this->card(5, 'x')]]),
		]);
		$card = $this->call('list_cards', ['boardId' => 1])['structuredContent']['items'][0]['cards'][0];
		$this->assertNull($card['doneAt']);
		$this->assertFalse($card['done']);
	}

	public function testCreateRefusesABadDuedate(): void {
		$this->cards->expects($this->never())->method('create');
		$this->assertRefused('duedate must be an ISO 8601 date or date-time', 'create_card', ['stackId' => 10, 'title' => 'x', 'duedate' => 'next week']);
	}

	public function testUpdateResendsTheCurrentValues(): void {
		$card = $this->card(5, 'Write spec', description: 'draft', duedate: '2026-12-10T00:00:00+00:00', done: null, startdate: '2026-12-01T00:00:00+00:00', color: 'ff0000');
		$this->cards->method('find')->with(5)->willReturn($card);
		$this->cards->expects($this->once())->method('update')
			->with(5, 'Write the spec', 10, 'plain', 'alice', 'draft', 3, '2026-12-10T00:00:00+00:00', null, null, null,
				'2026-12-01T00:00:00+00:00', 'ff0000')
			->willReturn($card);
		$this->cards->expects($this->never())->method('done');
		$this->call('update_card', ['id' => 5, 'title' => 'Write the spec']);
	}

	public function testUpdateDoneArchivedAndClearedDuedate(): void {
		$card = $this->card(5, 'Write spec', duedate: '2026-12-10T00:00:00+00:00');
		$this->cards->method('find')->willReturn($card);
		$this->cards->expects($this->once())->method('update')
			->with(5, 'Write spec', 10, 'plain', 'alice', '', 3, null, null, true, null, null, null)
			->willReturn($card);
		$this->cards->expects($this->once())->method('done')->with(5);
		$this->call('update_card', ['id' => 5, 'duedate' => '', 'done' => true, 'archived' => true]);
	}

	public function testADoneCardStaysDoneAfterAnUpdate(): void {
		$card = $this->card(5, 'Write spec', done: '2026-12-01T00:00:00+00:00');
		$this->cards->method('find')->willReturn($card);
		$this->cards->method('update')->willReturn($card);
		$this->cards->expects($this->once())->method('done')->with(5);
		$this->call('update_card', ['id' => 5, 'title' => 'x']);
	}

	public function testReopeningADoneCard(): void {
		$card = $this->card(5, 'Write spec', done: '2026-12-01T00:00:00+00:00');
		$this->cards->method('find')->willReturn($card);
		$this->cards->method('update')->willReturn($card);
		$this->cards->expects($this->never())->method('done');
		$this->call('update_card', ['id' => 5, 'done' => false]);
	}

	public function testUpdateKeepsArchivedWhenUnchanged(): void {
		$card = $this->card(5, 'Write spec', archived: true);
		$this->cards->method('find')->willReturn($card);
		$this->cards->expects($this->once())->method('update')
			->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), null, null)
			->willReturn($card);
		$this->call('update_card', ['id' => 5, 'archived' => true]);
	}

	public function testUpdateRefusals(): void {
		$this->cards->method('find')->willReturnCallback(fn (int $id): Card => match ($id) {
			5 => $this->card(5, 'Write spec'),
			default => throw new DoesNotExistException('x'),
		});
		$this->cards->method('update')->willThrowException(new StatusException('Operation not allowed. This board is archived.'));
		$this->assertRefused('Give at least one field to change', 'update_card', ['id' => 5]);
		$this->assertRefused('Not found: card 999999', 'update_card', ['id' => 999999, 'title' => 'x']);
		$this->assertRefused('Operation not allowed. This board is archived.', 'update_card', ['id' => 5, 'title' => 'x']);
	}

	public function testMoveCard(): void {
		$card = $this->card(5, 'Write spec', stackId: 11);
		$this->cards->expects($this->once())->method('reorder')->with(5, 11, 0)->willReturn([$card]);
		$this->cards->method('find')->with(5)->willReturn($card);
		$this->assertSame(11, $this->call('move_card', ['id' => 5, 'stackId' => 11])['structuredContent']['stackId']);
	}

	/**
	 * @return array<string, mixed> a comment as Deck's CommentService formats it
	 */
	private static function deckComment(int $id, string $message, string $actor = 'alice', ?array $replyTo = null): array {
		$comment = [
			'id' => $id, 'objectId' => 5, 'message' => $message, 'actorId' => $actor, 'actorType' => 'users',
			'actorDisplayName' => ucfirst($actor), 'creationDateTime' => '2026-12-01T20:00:00+00:00', 'mentions' => [],
		];
		return $replyTo === null ? $comment : $comment + ['replyTo' => $replyTo];
	}

	public function testListComments(): void {
		$this->comments->expects($this->once())->method('list')->with(5, 50, 0)->willReturn(new DataResponse([
			self::deckComment(8, 'second', replyTo: self::deckComment(7, 'first')),
			self::deckComment(7, 'first', 'bob'),
		]));
		$this->assertSame([
			['id' => 8, 'cardId' => 5, 'message' => 'second', 'author' => 'alice', 'authorName' => 'Alice', 'created' => '2026-12-01T20:00:00+00:00', 'replyTo' => 7],
			['id' => 7, 'cardId' => 5, 'message' => 'first', 'author' => 'bob', 'authorName' => 'Bob', 'created' => '2026-12-01T20:00:00+00:00', 'replyTo' => null],
		], $this->call('list_comments', ['cardId' => 5])['structuredContent']['items']);
	}

	public function testListCommentsInTheUserZoneWithALimit(): void {
		$this->userZone = 'America/New_York';
		$this->comments->expects($this->once())->method('list')->with(5, 2, 0)->willReturn(new DataResponse([self::deckComment(8, 'x')]));
		$this->assertSame('2026-12-01T15:00:00-05:00', $this->call('list_comments', ['cardId' => 5, 'limit' => 2])['structuredContent']['items'][0]['created']);
	}

	public function testAddAComment(): void {
		$this->comments->expects($this->once())->method('create')->with(5, 'Waiting on review', 0)
			->willReturn(new DataResponse(self::deckComment(9, 'Waiting on review')));
		$result = $this->call('add_comment', ['cardId' => 5, 'message' => 'Waiting on review'])['structuredContent'];
		$this->assertSame([9, 'Waiting on review', 'alice', null], [$result['id'], $result['message'], $result['author'], $result['replyTo']]);
	}

	public function testReplyToAComment(): void {
		$this->comments->expects($this->once())->method('create')->with(5, 'Done', 7)
			->willReturn(new DataResponse(self::deckComment(10, 'Done', replyTo: self::deckComment(7, 'first'))));
		$this->assertSame(7, $this->call('add_comment', ['cardId' => 5, 'message' => 'Done', 'replyTo' => 7])['structuredContent']['replyTo']);
	}

	public function testUpdateAndDeleteAComment(): void {
		$this->comments->expects($this->once())->method('update')->with(5, 9, 'Reviewed')->willReturn(new DataResponse(self::deckComment(9, 'Reviewed')));
		$this->comments->expects($this->once())->method('delete')->with(5, 9)->willReturn(new DataResponse([]));
		$this->assertSame('Reviewed', $this->call('update_comment', ['cardId' => 5, 'commentId' => 9, 'message' => 'Reviewed'])['structuredContent']['message']);
		$this->assertSame(['deleted' => 9], $this->call('delete_comment', ['cardId' => 5, 'commentId' => 9])['structuredContent']);
	}

	public function testCommentRefusals(): void {
		$this->comments->method('update')->willThrowException(new NoPermissionException('Only authors are allowed to edit their comment.'));
		$this->comments->method('list')->willThrowException(new NoPermissionException('Permission denied'));
		$this->comments->method('create')->willThrowException(new \OCA\Deck\BadRequestException('Message exceeds allowed character limit of 1000'));
		$this->comments->method('delete')->willThrowException(new \OCA\Deck\NotFoundException('No comment found.'));
		$this->assertRefused('Only authors are allowed to edit their comment.', 'update_comment', ['cardId' => 5, 'commentId' => 9, 'message' => 'x']);
		$this->assertRefused('Not permitted: card 5', 'list_comments', ['cardId' => 5]);
		$this->assertRefused('Message exceeds allowed character limit of 1000', 'add_comment', ['cardId' => 5, 'message' => 'x']);
		$this->assertRefused('No comment found.', 'delete_comment', ['cardId' => 5, 'commentId' => 9]);
		$this->assertRefused('message must not be empty', 'add_comment', ['cardId' => 5, 'message' => ' ']);
	}

	public function testDeleteCard(): void {
		$this->cards->expects($this->once())->method('delete')->with(5)->willReturn($this->card(5, 'Write spec'));
		$this->assertSame(['deleted' => 5], $this->call('delete_card', ['id' => 5])['structuredContent']);
	}

	public function testDeleteMapsNoPermission(): void {
		$this->cards->method('delete')->willThrowException(new NoPermissionException('Permission denied'));
		$this->assertRefused('Not permitted: card 5', 'delete_card', ['id' => 5]);
	}

	// Requirement: Assign users to a card

	public function testAssignmentToolsAreIdempotent(): void {
		$idempotent = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if (in_array($tool->name, ['assign_user', 'unassign_user'], true)) {
				$idempotent[$tool->name] = $tool->idempotent;
			}
		}
		$this->assertSame(['assign_user' => true, 'unassign_user' => true], $idempotent);
	}

	public function testCardsCarryTheirAssignedUsersOnly(): void {
		$this->cards->method('find')->with(7)->willReturn($this->card(7, 'Write spec', assigned: [['alice', 0], ['staff', 1], ['bob', 0]]));
		$this->assignments->expects($this->once())->method('assignUser')->with(7, 'alice')
			->willThrowException(new BadRequestException('The user is already assigned to the card'));

		// alice is already assigned: Deck says so after its edit check, and the card comes back unchanged.
		$result = $this->call('assign_user', ['cardId' => 7, 'userId' => 'alice'])['structuredContent'];
		$this->assertSame(['alice', 'bob'], $result['assignedUsers']);
	}

	public function testAssigningAnAssignedUserStillNeedsEditPermission(): void {
		$this->cards->method('find')->with(7)->willReturn($this->card(7, 'Write spec', assigned: [['alice', 0]]));
		$this->assignments->method('assignUser')->willThrowException(new NoPermissionException('Permission denied'));
		$this->assignments->method('unassignUser')->willThrowException(new NoPermissionException('Permission denied'));

		$this->assertRefused('Not permitted: card 7', 'assign_user', ['cardId' => 7, 'userId' => 'alice']);
		$this->assertRefused('Not permitted: card 7', 'unassign_user', ['cardId' => 7, 'userId' => 'bob']);
	}

	public function testAssignAUser(): void {
		$this->cards->method('find')->with(7)->willReturn($this->card(7, 'Write spec', assigned: [['bob', 0]]));
		$this->assignments->expects($this->once())->method('assignUser')->with(7, 'bob');

		$this->assertSame(['bob'], $this->call('assign_user', ['cardId' => 7, 'userId' => 'bob'])['structuredContent']['assignedUsers']);
	}

	public function testUnassignAUser(): void {
		$this->cards->method('find')->with(7)->willReturn($this->card(7, 'Write spec'));
		$this->assignments->expects($this->once())->method('unassignUser')->with(7, 'bob');

		$this->assertSame([], $this->call('unassign_user', ['cardId' => 7, 'userId' => 'bob'])['structuredContent']['assignedUsers']);
	}

	public function testUnassignAnAbsentUserReturnsTheCard(): void {
		$this->cards->method('find')->with(7)->willReturn($this->card(7, 'Write spec', assigned: [['alice', 0]]));
		$this->assignments->expects($this->once())->method('unassignUser')->with(7, 'bob')
			->willThrowException(new NotFoundException('No assignment for bobfound.'));

		$this->assertSame(['alice'], $this->call('unassign_user', ['cardId' => 7, 'userId' => 'bob'])['structuredContent']['assignedUsers']);
	}

	public function testDecksRefusalReachesTheClient(): void {
		$this->cards->method('find')->with(7)->willReturn($this->card(7, 'Write spec'));
		$this->assignments->method('assignUser')->willThrowException(new BadRequestException('The user is not part of the board'));

		$this->assertRefused('The user is not part of the board', 'assign_user', ['cardId' => 7, 'userId' => 'mallory']);
	}

	public function testARefusalThatLeavesTheUserElsewhereReachesTheClient(): void {
		// Deck's "no assignment" kind of error, but the card still holds bob: not the idempotent case.
		$this->cards->method('find')->with(7)->willReturn($this->card(7, 'Write spec', assigned: [['bob', 0]]));
		$this->assignments->method('unassignUser')->willThrowException(new NotFoundException('Assignment not found'));

		$this->assertRefused('Assignment not found', 'unassign_user', ['cardId' => 7, 'userId' => 'bob']);
	}

	public function testAssignOnAnUnknownCard(): void {
		$this->assignments->method('assignUser')->willThrowException(new NoPermissionException('Permission denied'));

		$this->assertRefused('Not permitted: card 999999', 'assign_user', ['cardId' => 999999, 'userId' => 'bob']);
		$this->assertRefused('Missing required argument: userId', 'assign_user', ['cardId' => 7]);
	}

	/**
	 * Requirements: Bundled tools mark text by other people, and Open-world hints of bundled tools (security-model).
	 */
	public function testMarksUntrustedFieldsAndOpenWorldTools(): void {
		$marks = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if ($tool->openWorld || $tool->untrusted !== []) {
				$marks[$tool->name] = [$tool->openWorld, $tool->untrusted];
			}
		}
		$this->assertSame([
			'list_boards' => [false, ['items[].title']],
			'list_cards' => [false, ['items[].title', 'items[].cards[].title', 'items[].cards[].description', 'items[].cards[].labels[]']],
			'update_card' => [false, ['title', 'description', 'labels[]']],
			'move_card' => [false, ['title', 'description', 'labels[]']],
			'list_comments' => [false, ['items[].message', 'items[].authorName']],
			'add_comment' => [true, []],
			'update_comment' => [true, []],
			'assign_user' => [true, ['title', 'description', 'labels[]']],
			'unassign_user' => [false, ['title', 'description', 'labels[]']],
			'move_stack' => [false, ['title']],
		], $marks);
	}

	private function stack(int $id, string $title, int $boardId = 1, int $order = 0): Stack&MockObject {
		$stack = $this->createMock(Stack::class);
		$stack->method('getId')->willReturn($id);
		$stack->method('getTitle')->willReturn($title);
		$stack->method('getBoardId')->willReturn($boardId);
		$stack->method('getOrder')->willReturn($order);
		return $stack;
	}

	public function testCreateAStackAfterTheLastOne(): void {
		$this->stacks->method('findAll')->with(1)->willReturn([
			$this->json(['id' => 10, 'title' => 'To do', 'order' => 0]),
			$this->json(['id' => 11, 'title' => 'Done', 'order' => 4]),
		]);
		$this->stacks->expects($this->once())->method('create')->with('Paused', 1, 5)->willReturn($this->stack(12, 'Paused', 1, 5));
		$this->assertSame(['id' => 12, 'boardId' => 1, 'title' => 'Paused', 'order' => 5], $this->call('create_stack', ['boardId' => 1, 'title' => 'Paused'])['structuredContent']);
	}

	public function testCreateAStackOnAnEmptyBoard(): void {
		$this->stacks->method('findAll')->willReturn([]);
		$this->stacks->expects($this->once())->method('create')->with('To do', 1, 0)->willReturn($this->stack(10, 'To do'));
		$this->call('create_stack', ['boardId' => 1, 'title' => 'To do']);
	}

	public function testCreateAStackAtAPosition(): void {
		$this->stacks->expects($this->never())->method('findAll');
		$this->stacks->expects($this->once())->method('create')->with('First', 1, 0)->willReturn($this->stack(12, 'First'));
		$this->call('create_stack', ['boardId' => 1, 'title' => 'First', 'order' => 0]);
	}

	public function testCreateAStackRefusesAnEmptyTitle(): void {
		$this->stacks->expects($this->never())->method('create');
		$this->assertRefused('title must not be empty', 'create_stack', ['boardId' => 1, 'title' => '  ']);
	}

	public function testCreateAStackOnAnUnknownBoard(): void {
		$this->stacks->method('findAll')->willThrowException(new DoesNotExistException(''));
		$this->assertRefused('Not found: board 999999', 'create_stack', ['boardId' => 999999, 'title' => 'x']);
	}

	public function testRenameAStackKeepsItsBoardAndPosition(): void {
		$this->stacks->method('find')->with(10)->willReturn($this->stack(10, 'To do', 1, 2));
		$this->stacks->expects($this->once())->method('update')->with(10, 'Upcoming', 1, 2, 0)->willReturn($this->stack(10, 'Upcoming', 1, 2));
		$this->assertSame(['id' => 10, 'boardId' => 1, 'title' => 'Upcoming', 'order' => 2], $this->call('update_stack', ['id' => 10, 'title' => 'Upcoming'])['structuredContent']);
	}

	public function testRenameAStackRefusesAMissingTitle(): void {
		$this->stacks->expects($this->never())->method('update');
		$this->assertRefused('Missing required argument: title', 'update_stack', ['id' => 10]);
	}

	public function testMoveAStack(): void {
		$this->stacks->method('find')->with(11)->willReturn($this->stack(11, 'Done', 1, 1));
		$this->stacks->method('findAll')->with(1)->willReturn([
			$this->json(['id' => 10, 'title' => 'To do', 'order' => 0]),
			$this->json(['id' => 11, 'title' => 'Done', 'order' => 1]),
			$this->json(['id' => 12, 'title' => 'Paused', 'order' => 2]),
		]);
		$updates = [];
		$this->stacks->expects($this->exactly(2))->method('update')->willReturnCallback(function (int $id, string $title, int $boardId, int $order, ?int $deletedAt) use (&$updates): Stack {
			$updates[] = [$id, $title, $boardId, $order, $deletedAt];
			return $this->stack($id, $title, $boardId, $order);
		});
		$this->assertSame(['id' => 11, 'boardId' => 1, 'title' => 'Done', 'order' => 2], $this->call('move_stack', ['id' => 11, 'order' => 5])['structuredContent']);
		$this->assertSame([[12, 'Paused', 1, 1, 0], [11, 'Done', 1, 2, 0]], $updates);
	}

	public function testMoveAStackRefusesANegativeOrder(): void {
		$this->stacks->expects($this->never())->method('update');
		$this->assertRefused('order must be an integer of 0 or more', 'move_stack', ['id' => 11, 'order' => -1]);
	}

	public function testDeleteAStack(): void {
		$this->stacks->expects($this->once())->method('delete')->with(11)->willReturn($this->stack(11, 'Done'));
		$this->assertSame(['deleted' => 11], $this->call('delete_stack', ['id' => 11])['structuredContent']);
	}

	public function testUnknownStack(): void {
		$this->stacks->method('delete')->willThrowException(new NoPermissionException('Permission denied'));
		$this->assertRefused('Not permitted: stack 999999', 'delete_stack', ['id' => 999999]);
	}
}
