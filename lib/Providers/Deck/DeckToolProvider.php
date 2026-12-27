<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Deck;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCA\Deck\BadRequestException;
use OCA\Deck\Db\Card;
use OCA\Deck\Db\Stack;
use OCA\Deck\Model\OptionalNullableValue;
use OCA\Deck\NoPermissionException;
use OCA\Deck\NotFoundException;
use OCA\Deck\Service\AssignmentService;
use OCA\Deck\Service\BoardService;
use OCA\Deck\Service\CardService;
use OCA\Deck\Service\CommentService;
use OCA\Deck\Service\StackService;
use OCA\Deck\StatusException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDateTimeZone;

/**
 * Boards and cards from the Deck app.
 *
 * Deck has no OCP API, so this calls the app's internal OCA\Deck\Service\BoardService,
 * StackService, CardService, CommentService and AssignmentService (written against Deck 1.18.7,
 * checked on 1.19.3). They check Deck's own board
 * permissions for the signed-in user. Chorus builds this provider only for users with Deck
 * enabled, so these classes are always there when it runs.
 */
class DeckToolProvider implements IToolProvider {
	private const ISO_8601 = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/';
	/** deck_list_cards lists at most this many cards in one call. */
	private const MAX_CARDS = 500;
	/** deck_list_cards cuts each card description to this many characters. */
	private const MAX_DESCRIPTION = 10000;

	public function __construct(
		private BoardService $boards,
		private StackService $stacks,
		private CardService $cards,
		private IDateTimeZone $dateTimeZone,
		private CommentService $comments,
		private AssignmentService $assignments,
	) {
	}

	public function getTools(ToolContext $context): array {
		$id = static fn (string $what): array => ['type' => 'integer', 'minimum' => 1, 'description' => $what];
		$cardId = $id('Card id from deck_list_cards.');
		$stackId = $id('Stack (column) id from deck_list_cards.');
		$duedate = ['type' => 'string', 'description' => 'Due date: an ISO 8601 date or date-time, for example "2026-12-10" or "2026-12-10T17:00:00-05:00".'];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];
		$stackTitle = ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Title.'];
		$userId = ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'description' => 'Nextcloud user id, for example from a card\'s assignedUsers.'];

		return [
			new ToolDefinition('list_boards', 'List boards', 'List the user\'s Deck boards.', $object([], []), readOnly: true, untrusted: ['items[].title']),
			new ToolDefinition(
				'list_cards', 'List cards',
				'List the stacks (columns) of a board in order, each with its cards. Archived cards are left out. At most '
					. self::MAX_CARDS . ' cards are listed, stacks past that with no cards, and each description is cut to '
					. self::MAX_DESCRIPTION . ' characters; truncated says when. Pass stackId to page through a large board one stack at a time; one stack also shows at most ' . self::MAX_CARDS . ' cards.'
					. ' Do not write a cut description back with deck_update_card: that drops the rest.'
					. ' Each card carries created, lastModified and doneAt (null until done). Deck also updates lastModified when it reorders the cards of a stack, so tell a card\'s age by doneAt or created.',
				$object(['boardId' => $id('Board id from deck_list_boards.'), 'stackId' => $id('List only this stack (column) of the board.')], ['boardId']),
				readOnly: true,
				untrusted: ['items[].title', 'items[].cards[].title', 'items[].cards[].description', 'items[].cards[].labels[]'],
				loggedArguments: ['boardId', 'stackId'],
			),
			new ToolDefinition(
				'create_card', 'Create a card', 'Add a card to the top of a stack.',
				$object([
					'stackId' => $stackId,
					'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Title.'],
					'description' => ['type' => 'string', 'description' => 'Description, in Markdown.'],
					'duedate' => $duedate,
				], ['stackId', 'title']),
				destructive: false,
				openWorld: false,
				loggedArguments: ['stackId'],
			),
			new ToolDefinition(
				'update_card', 'Update a card',
				'Change the given fields of a card and keep the rest. An empty duedate removes it.',
				$object([
					'id' => $cardId,
					'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Title.'],
					'description' => ['type' => 'string', 'description' => 'Description, in Markdown. Replaces the whole description.'],
					'duedate' => $duedate,
					'done' => ['type' => 'boolean', 'description' => 'Whether the card is done.'],
					'archived' => ['type' => 'boolean', 'description' => 'Whether the card is archived.'],
				], ['id']),
				destructive: true, idempotent: true,
				openWorld: false,
				untrusted: ['title', 'description', 'labels[]'],
				loggedArguments: ['id'],
			),
			new ToolDefinition(
				'move_card', 'Move a card', 'Move a card to a stack, at a position (0 is the top).',
				$object(['id' => $cardId, 'stackId' => $stackId, 'order' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Position in the stack. Default 0, the top.']], ['id', 'stackId']),
				destructive: false,
				openWorld: false,
				untrusted: ['title', 'description', 'labels[]'],
				loggedArguments: ['id', 'stackId'],
			),
			new ToolDefinition(
				'delete_card', 'Delete a card', 'Delete a card. Deck keeps deleted cards for a while and can restore them.',
				$object(['id' => $cardId], ['id']),
				destructive: true,
				openWorld: false,
				loggedArguments: ['id'],
			),
			new ToolDefinition(
				'list_comments', 'List card comments', 'List the comments on a card, newest first.',
				$object(['cardId' => $cardId, 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'At most this many comments. Default 50.']], ['cardId']),
				readOnly: true,
				untrusted: ['items[].message', 'items[].authorName'],
				loggedArguments: ['cardId'],
			),
			new ToolDefinition(
				'add_comment', 'Comment on a card', 'Add a comment to a card. Mention someone with @ and their user id.',
				$object([
					'cardId' => $cardId,
					'message' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000, 'description' => 'The comment, in plain text.'],
					'replyTo' => $id('Id of the comment this one answers.'),
				], ['cardId', 'message']),
				destructive: false,
				openWorld: true,
				loggedArguments: ['cardId', 'replyTo'],
			),
			new ToolDefinition(
				'update_comment', 'Edit a comment', 'Replace the text of a comment. Only its author can.',
				$object([
					'cardId' => $cardId,
					'commentId' => $id('Comment id from deck_list_comments.'),
					'message' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000, 'description' => 'The new text.'],
				], ['cardId', 'commentId', 'message']),
				destructive: true, idempotent: true,
				openWorld: true,
				loggedArguments: ['cardId', 'commentId'],
			),
			new ToolDefinition(
				'delete_comment', 'Delete a comment', 'Delete a comment. Only its author can.',
				$object(['cardId' => $cardId, 'commentId' => $id('Comment id from deck_list_comments.')], ['cardId', 'commentId']),
				destructive: true,
				openWorld: false,
				loggedArguments: ['cardId', 'commentId'],
			),
			new ToolDefinition(
				'assign_user', 'Assign a user to a card',
				'Assign a user to a card. The user must be able to reach the board; Deck notifies them. Assigning someone already assigned changes nothing.',
				$object(['cardId' => $cardId, 'userId' => $userId], ['cardId', 'userId']),
				destructive: false,
				idempotent: true,
				openWorld: true,
				untrusted: ['title', 'description', 'labels[]'],
				loggedArguments: ['cardId', 'userId'],
			),
			new ToolDefinition(
				'unassign_user', 'Remove a user from a card',
				'Remove a user\'s assignment from a card. Removing someone not assigned changes nothing.',
				$object(['cardId' => $cardId, 'userId' => $userId], ['cardId', 'userId']),
				destructive: false,
				idempotent: true,
				openWorld: false,
				untrusted: ['title', 'description', 'labels[]'],
				loggedArguments: ['cardId', 'userId'],
			),
			new ToolDefinition(
				'create_stack', 'Create a stack',
				'Add a stack (column) to a board, at a position (0 is the first). Default: after the last stack.',
				$object([
					'boardId' => $id('Board id from deck_list_boards.'),
					'title' => $stackTitle,
					'order' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Position among the board\'s stacks. Default: last.'],
				], ['boardId', 'title']),
				destructive: false,
				openWorld: false,
				loggedArguments: ['boardId'],
			),
			new ToolDefinition(
				'update_stack', 'Rename a stack', 'Change the title of a stack (column) and keep its position.',
				$object(['id' => $stackId, 'title' => $stackTitle], ['id', 'title']),
				destructive: true, idempotent: true,
				openWorld: false,
				loggedArguments: ['id'],
			),
			new ToolDefinition(
				'move_stack', 'Move a stack',
				'Move a stack (column) to a position among its board\'s stacks (0 is the first). A position past the last stack puts it last.',
				$object(['id' => $stackId, 'order' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Position among the board\'s stacks.']], ['id', 'order']),
				destructive: false,
				openWorld: false,
				untrusted: ['title'],
				loggedArguments: ['id'],
			),
			new ToolDefinition(
				'delete_stack', 'Delete a stack',
				'Delete a stack (column) with all its cards. Deck keeps deleted stacks for a while and can restore them.',
				$object(['id' => $stackId], ['id']),
				destructive: true,
				openWorld: false,
				loggedArguments: ['id'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		// Due dates without an offset are read, and all due dates shown, in the user's time zone.
		$zone = $this->dateTimeZone->getTimeZone(false, $userId);
		[$kind, $id] = match ($name) {
			'list_cards' => ['board', self::int($arguments, 'boardId')],
			'create_card' => ['stack', self::int($arguments, 'stackId')],
			'create_stack' => ['board', self::int($arguments, 'boardId')],
			'update_stack', 'move_stack', 'delete_stack' => ['stack', self::int($arguments, 'id')],
			'update_card', 'move_card', 'delete_card' => ['card', self::int($arguments, 'id')],
			'list_comments', 'add_comment', 'update_comment', 'delete_comment', 'assign_user', 'unassign_user' => ['card', self::int($arguments, 'cardId')],
			default => ['board', 0],
		};
		try {
			return match ($name) {
				'list_boards' => $this->listBoards(),
				'list_cards' => $this->listCards($id, isset($arguments['stackId']) ? self::int($arguments, 'stackId') : null, $zone),
				'create_card' => $this->createCard($userId, $id, $arguments, $zone),
				'update_card' => $this->updateCard($id, $arguments, $zone),
				'move_card' => $this->moveCard($id, self::int($arguments, 'stackId'), $arguments['order'] ?? 0, $zone),
				'delete_card' => $this->deleteCard($id),
				'list_comments' => $this->listComments($id, $arguments['limit'] ?? 50, $zone),
				'add_comment' => $this->addComment($id, $arguments, $zone),
				'update_comment' => $this->updateComment($id, self::int($arguments, 'commentId'), $arguments, $zone),
				'delete_comment' => $this->deleteComment($id, self::int($arguments, 'commentId')),
				'assign_user' => $this->assign($id, self::userId($arguments), true, $zone),
				'unassign_user' => $this->assign($id, self::userId($arguments), false, $zone),
				'create_stack' => $this->createStack($id, self::stackTitle($arguments), $arguments['order'] ?? null),
				'update_stack' => $this->renameStack($id, self::stackTitle($arguments)),
				'move_stack' => $this->moveStack($id, $arguments['order'] ?? null),
				'delete_stack' => $this->deleteStack($id),
				default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
			};
		} catch (DoesNotExistException) {
			throw new InvalidToolArgumentException('Not found: ' . $kind . ' ' . $id);
		} catch (NoPermissionException) {
			throw new InvalidToolArgumentException('Not permitted: ' . $kind . ' ' . $id);
		} catch (StatusException $e) {
			throw new InvalidToolArgumentException($e->getMessage());
		}
	}

	private function listBoards(): ToolResult {
		$boards = [];
		foreach ($this->boards->findAll() as $board) {
			$json = $board->jsonSerialize();
			if ((int)($json['deletedAt'] ?? 0) > 0) {
				continue;
			}
			$boards[] = [
				'id' => (int)($json['id'] ?? 0),
				'title' => (string)($json['title'] ?? ''),
				'color' => $json['color'] ?? null,
				'archived' => (bool)($json['archived'] ?? false),
			];
		}
		return ToolResult::list($boards);
	}

	/**
	 * The board's stacks with their cards, bounded: at most MAX_CARDS cards, filled in stack and
	 * card order, and each description cut to MAX_DESCRIPTION characters.
	 */
	private function listCards(int $boardId, ?int $stackId, \DateTimeZone $zone): ToolResult {
		$stacks = array_map(static fn (\JsonSerializable $stack): array => $stack->jsonSerialize(), $this->stacks->findAll($boardId));
		if ($stackId !== null) {
			$stacks = array_filter($stacks, static fn (array $stack): bool => (int)($stack['id'] ?? 0) === $stackId);
			if ($stacks === []) {
				throw new InvalidToolArgumentException('Not found: stack ' . $stackId);
			}
		}
		usort($stacks, static fn (array $a, array $b): int => [(int)($a['order'] ?? 0), (int)($a['id'] ?? 0)] <=> [(int)($b['order'] ?? 0), (int)($b['id'] ?? 0)]);
		$left = self::MAX_CARDS;
		$truncated = false;
		$items = [];
		foreach ($stacks as $stack) {
			$cards = [];
			foreach (is_array($stack['cards'] ?? null) ? $stack['cards'] : [] as $card) {
				if (!$card instanceof Card || $card->getArchived()) {
					continue;
				}
				if ($left === 0) {
					$truncated = true;
					break;
				}
				$left--;
				$fields = self::fields($card, $zone);
				if ($fields['description'] !== null && mb_strlen($fields['description']) > self::MAX_DESCRIPTION) {
					$fields['description'] = mb_substr($fields['description'], 0, self::MAX_DESCRIPTION);
					$truncated = true;
				}
				$cards[] = $fields;
			}
			$items[] = ['id' => (int)($stack['id'] ?? 0), 'title' => (string)($stack['title'] ?? ''), 'cards' => $cards];
		}
		return ToolResult::data(['items' => $items, 'truncated' => $truncated]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function createCard(string $userId, int $stackId, array $arguments, \DateTimeZone $zone): ToolResult {
		$title = self::string($arguments, 'title');
		if ($title === null || trim($title) === '') {
			throw new InvalidToolArgumentException('Missing required argument: title');
		}
		$duedate = self::duedate($arguments, $zone);
		$card = $this->cards->create($title, $stackId, 'plain', 0, $userId, self::string($arguments, 'description') ?? '', $duedate === '' ? null : $duedate);
		return $this->cardResult($card->getId(), $zone);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function updateCard(int $id, array $arguments, \DateTimeZone $zone): ToolResult {
		$title = self::string($arguments, 'title');
		$description = self::string($arguments, 'description');
		$duedate = self::duedate($arguments, $zone);
		$done = self::bool($arguments, 'done');
		$archived = self::bool($arguments, 'archived');
		if ($title === null && $description === null && $duedate === null && $done === null && $archived === null) {
			throw new InvalidToolArgumentException('Give at least one field to change');
		}
		if ($title !== null && trim($title) === '') {
			throw new InvalidToolArgumentException('title must not be empty');
		}
		$card = $this->cards->find($id);
		$isDone = $done ?? ($card->getDone() !== null);
		// CardService::update() resets every field it is not given, so the card's current values
		// go back in for the fields this call does not change. Done goes through done() afterwards:
		// update() clears it when given null, and Deck 1.19 refuses any other value there.
		$this->cards->update(
			$id,
			$title ?? $card->getTitle(),
			$card->getStackId(),
			$card->getType(),
			$card->getOwner(),
			$description ?? ($card->getDescription() ?? ''),
			$card->getOrder(),
			$duedate === null ? self::format($card->getDuedate()) : ($duedate === '' ? null : $duedate),
			null,
			($archived === null || $archived === $card->getArchived()) ? null : $archived,
			null,
			self::format($card->getStartdate()),
			$this->colorArgument($card->getColor()),
		);
		if ($isDone) {
			$this->cards->done($id);
		}
		return $this->cardResult($id, $zone);
	}

	/**
	 * Deck 1.18 takes the color as ?string, Deck 1.19 as ?OptionalNullableValue.
	 */
	private function colorArgument(?string $color): string|OptionalNullableValue|null {
		$type = (new \ReflectionMethod($this->cards, 'update'))->getParameters()[12]->getType();
		return $type instanceof \ReflectionNamedType && $type->getName() === OptionalNullableValue::class
			? new OptionalNullableValue($color)
			: $color;
	}

	private function moveCard(int $id, int $stackId, mixed $order, \DateTimeZone $zone): ToolResult {
		if (!is_int($order) || $order < 0) {
			throw new InvalidToolArgumentException('order must be an integer of 0 or more');
		}
		$this->cards->reorder($id, $stackId, $order);
		return $this->cardResult($id, $zone);
	}

	private function deleteCard(int $id): ToolResult {
		$this->cards->delete($id);
		return ToolResult::data(['deleted' => $id]);
	}

	/**
	 * Without an order the stack goes after the board's last one, as Deck's web interface adds it.
	 */
	private function createStack(int $boardId, string $title, mixed $order): ToolResult {
		if ($order === null) {
			$order = 0;
			foreach ($this->stacks->findAll($boardId) as $stack) {
				$order = max($order, (int)($stack->jsonSerialize()['order'] ?? 0) + 1);
			}
		} elseif (!is_int($order) || $order < 0) {
			throw new InvalidToolArgumentException('order must be an integer of 0 or more');
		}
		return self::stackResult($this->stacks->create($title, $boardId, $order));
	}

	/**
	 * StackService::update() sets every field, so the stack's board, order and deletedAt go back in.
	 * deletedAt must stay 0, not null: Deck lists only stacks whose deleted_at is 0.
	 */
	private function renameStack(int $id, string $title): ToolResult {
		$stack = $this->stacks->find($id);
		return self::stackResult($this->stacks->update($id, $title, $stack->getBoardId(), $stack->getOrder(), $stack->getDeletedAt()));
	}

	/**
	 * Puts the stack at $order and renumbers the board's stacks from 0, through update() for each
	 * stack whose order changes. StackService::reorder() is not used: in Deck 1.18 and 1.19 it
	 * renumbers the other stacks but leaves the moved one where it was.
	 */
	private function moveStack(int $id, mixed $order): ToolResult {
		if ($order === null) {
			throw new InvalidToolArgumentException('Missing required argument: order');
		}
		if (!is_int($order) || $order < 0) {
			throw new InvalidToolArgumentException('order must be an integer of 0 or more');
		}
		$moved = $this->stacks->find($id);
		$boardId = $moved->getBoardId();
		$stacks = array_map(static fn (\JsonSerializable $stack): array => $stack->jsonSerialize(), $this->stacks->findAll($boardId));
		usort($stacks, static fn (array $a, array $b): int => [(int)($a['order'] ?? 0), (int)($a['id'] ?? 0)] <=> [(int)($b['order'] ?? 0), (int)($b['id'] ?? 0)]);
		$stacks = array_values(array_filter($stacks, static fn (array $stack): bool => (int)($stack['id'] ?? 0) !== $id));
		$order = min($order, count($stacks));
		array_splice($stacks, $order, 0, [['id' => $id, 'title' => $moved->getTitle(), 'order' => $moved->getOrder()]]);
		foreach ($stacks as $position => $stack) {
			if ((int)($stack['order'] ?? 0) !== $position) {
				$this->stacks->update((int)$stack['id'], (string)($stack['title'] ?? ''), $boardId, $position, 0);
			}
		}
		return ToolResult::data(['id' => $id, 'boardId' => $boardId, 'title' => $moved->getTitle(), 'order' => $order]);
	}

	private function deleteStack(int $id): ToolResult {
		$this->stacks->delete($id);
		return ToolResult::data(['deleted' => $id]);
	}

	private static function stackResult(Stack $stack): ToolResult {
		return ToolResult::data(['id' => $stack->getId(), 'boardId' => $stack->getBoardId(), 'title' => $stack->getTitle(), 'order' => $stack->getOrder()]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function stackTitle(array $arguments): string {
		$title = self::string($arguments, 'title');
		if ($title === null || trim($title) === '') {
			throw new InvalidToolArgumentException($title === null ? 'Missing required argument: title' : 'title must not be empty');
		}
		return $title;
	}

	/**
	 * Assigns or removes a user. Idempotent: a user already in the wanted state leaves the card as it
	 * is, instead of Deck's "already assigned" or "no assignment" error.
	 *
	 * Deck is always asked, so its edit check runs first: a member who may only read the board is
	 * refused even when the user is already in the wanted state. Deck's AssignmentService refuses
	 * an existing assignment with a BadRequestException and a missing one with a
	 * NotFoundException, both after that check; the card then shows whether the user is already
	 * where the call wants them.
	 */
	private function assign(int $cardId, string $userId, bool $assign, \DateTimeZone $zone): ToolResult {
		try {
			if ($assign) {
				$this->assignments->assignUser($cardId, $userId);
			} else {
				$this->assignments->unassignUser($cardId, $userId);
			}
		} catch (BadRequestException|NotFoundException $e) {
			$card = self::fields($this->cards->find($cardId), $zone);
			$expected = $assign ? $e instanceof BadRequestException : $e instanceof NotFoundException;
			if (!$expected || in_array($userId, $card['assignedUsers'], true) !== $assign) {
				throw $e;
			}
			return ToolResult::data($card);
		}
		return $this->cardResult($cardId, $zone);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function userId(array $arguments): string {
		$userId = self::string($arguments, 'userId');
		if ($userId === null || trim($userId) === '') {
			throw new InvalidToolArgumentException($userId === null ? 'Missing required argument: userId' : 'userId must not be empty');
		}
		return $userId;
	}

	private function listComments(int $cardId, mixed $limit, \DateTimeZone $zone): ToolResult {
		if (!is_int($limit) || $limit < 1 || $limit > 200) {
			throw new InvalidToolArgumentException('limit must be an integer from 1 to 200');
		}
		$comments = $this->comments->list($cardId, $limit, 0)->getData();
		return ToolResult::list(array_values(array_map(
			static fn (array $comment): array => self::commentFields($comment, $zone),
			array_filter(is_array($comments) ? $comments : [], 'is_array'),
		)));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function addComment(int $cardId, array $arguments, \DateTimeZone $zone): ToolResult {
		$replyTo = $arguments['replyTo'] ?? 0;
		if ($replyTo !== 0) {
			$replyTo = self::int($arguments, 'replyTo');
		}
		$comment = $this->comments->create($cardId, self::message($arguments), $replyTo)->getData();
		return ToolResult::data(self::commentFields(is_array($comment) ? $comment : [], $zone));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function updateComment(int $cardId, int $commentId, array $arguments, \DateTimeZone $zone): ToolResult {
		$message = self::message($arguments);
		try {
			$comment = $this->comments->update($cardId, $commentId, $message)->getData();
		} catch (NoPermissionException $e) {
			throw self::authorOnly($e);
		}
		return ToolResult::data(self::commentFields(is_array($comment) ? $comment : [], $zone));
	}

	private function deleteComment(int $cardId, int $commentId): ToolResult {
		try {
			$this->comments->delete($cardId, $commentId);
		} catch (NoPermissionException $e) {
			throw self::authorOnly($e);
		}
		return ToolResult::data(['deleted' => $commentId]);
	}

	/**
	 * Deck refuses someone else's comment with its own message; other refusals stay generic.
	 */
	private static function authorOnly(NoPermissionException $e): \Throwable {
		return str_starts_with($e->getMessage(), 'Only authors') ? new InvalidToolArgumentException($e->getMessage()) : $e;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function message(array $arguments): string {
		$message = self::string($arguments, 'message');
		if ($message === null || trim($message) === '') {
			throw new InvalidToolArgumentException($message === null ? 'Missing required argument: message' : 'message must not be empty');
		}
		return $message;
	}

	/**
	 * @param array<array-key, mixed> $comment a comment as Deck's CommentService formats it
	 * @return array{id: int, cardId: int, message: string, author: string, authorName: string, created: ?string, replyTo: ?int}
	 */
	private static function commentFields(array $comment, \DateTimeZone $zone): array {
		$created = is_string($comment['creationDateTime'] ?? null) ? date_create_immutable($comment['creationDateTime']) : false;
		$replyTo = $comment['replyTo'] ?? null;
		return [
			'id' => (int)($comment['id'] ?? 0),
			'cardId' => (int)($comment['objectId'] ?? 0),
			'message' => (string)($comment['message'] ?? ''),
			'author' => (string)($comment['actorId'] ?? ''),
			'authorName' => (string)($comment['actorDisplayName'] ?? $comment['actorId'] ?? ''),
			'created' => $created === false ? null : $created->setTimezone($zone)->format('c'),
			'replyTo' => is_array($replyTo) && isset($replyTo['id']) ? (int)$replyTo['id'] : null,
		];
	}

	private function cardResult(int $id, \DateTimeZone $zone): ToolResult {
		return ToolResult::data(self::fields($this->cards->find($id), $zone));
	}

	/**
	 * @return array{id: int, stackId: int, title: string, description: ?string, duedate: ?string, done: bool, archived: bool, labels: list<string>, assignedUsers: list<string>, created: ?string, lastModified: ?string, doneAt: ?string}
	 */
	private static function fields(Card $card, \DateTimeZone $zone): array {
		$json = $card->jsonSerialize();
		$labels = [];
		foreach ((array)($json['labels'] ?? []) as $label) {
			$label = $label instanceof \JsonSerializable ? $label->jsonSerialize() : $label;
			if (is_array($label) && is_string($label['title'] ?? null)) {
				$labels[] = $label['title'];
			}
		}
		// Users only: Deck also assigns groups (type 1) and teams (type 7), which these tools do not.
		$assignedUsers = [];
		foreach ((array)($json['assignedUsers'] ?? []) as $assignment) {
			$assignment = $assignment instanceof \JsonSerializable ? $assignment->jsonSerialize() : $assignment;
			$participant = is_array($assignment) ? ($assignment['participant'] ?? null) : null;
			$participant = $participant instanceof \JsonSerializable ? $participant->jsonSerialize() : $participant;
			if (is_array($assignment) && (int)($assignment['type'] ?? -1) === 0 && is_array($participant) && is_string($participant['uid'] ?? null)) {
				$assignedUsers[] = $participant['uid'];
			}
		}
		$description = $card->getDescription();
		return [
			'id' => $card->getId(),
			'stackId' => $card->getStackId(),
			'title' => $card->getTitle(),
			'description' => $description === '' ? null : $description,
			'duedate' => self::format($card->getDuedate(), $zone),
			'done' => $card->getDone() !== null,
			'archived' => $card->getArchived(),
			'labels' => $labels,
			'assignedUsers' => $assignedUsers,
			'created' => self::format(self::unix($card->getCreatedAt()), $zone),
			// Deck also sets lastModified in CardService::reorder, for every card of the stack.
			'lastModified' => self::format(self::unix($card->getLastModified()), $zone),
			'doneAt' => self::format($card->getDone(), $zone),
		];
	}

	/**
	 * A Deck unix time (seconds) as a date-time, or null when Deck has none.
	 */
	private static function unix(?int $seconds): ?DateTimeImmutable {
		return $seconds === null || $seconds <= 0 ? null : (new DateTimeImmutable('@' . $seconds));
	}

	/**
	 * In $zone when given; without it, in the time's own zone (to hand a value back to Deck as is).
	 */
	private static function format(?DateTimeInterface $time, ?\DateTimeZone $zone = null): ?string {
		if ($time === null) {
			return null;
		}
		return $zone === null ? $time->format('c') : DateTimeImmutable::createFromInterface($time)->setTimezone($zone)->format('c');
	}

	/**
	 * The duedate argument as Deck takes it: null when absent, '' to clear, else ISO 8601 in UTC.
	 * A value without an offset is read in $zone; a date is midnight there. Deck stores the clock
	 * time it is given without its zone and reads it back as UTC, as its web interface sends UTC,
	 * so the time goes to Deck converted to UTC.
	 *
	 * @param array<string, mixed> $arguments
	 */
	private static function duedate(array $arguments, \DateTimeZone $zone): ?string {
		$value = self::string($arguments, 'duedate');
		if ($value === null || $value === '') {
			return $value;
		}
		$time = preg_match(self::ISO_8601, $value) === 1 ? date_create_immutable($value, $zone) : false;
		$errors = DateTimeImmutable::getLastErrors();
		if ($time === false || ($errors !== false && $errors['warning_count'] > 0)) {
			throw new InvalidToolArgumentException('duedate must be an ISO 8601 date or date-time');
		}
		return $time->setTimezone(new \DateTimeZone('UTC'))->format('c');
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function int(array $arguments, string $key): int {
		$value = $arguments[$key] ?? null;
		if (!is_int($value) || $value < 1) {
			throw new InvalidToolArgumentException($value === null ? 'Missing required argument: ' . $key : $key . ' must be a positive integer');
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function string(array $arguments, string $key): ?string {
		$value = $arguments[$key] ?? null;
		if ($value !== null && !is_string($value)) {
			throw new InvalidToolArgumentException($key . ' must be a string');
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function bool(array $arguments, string $key): ?bool {
		$value = $arguments[$key] ?? null;
		if ($value !== null && !is_bool($value)) {
			throw new InvalidToolArgumentException($key . ' must be a boolean');
		}
		return $value;
	}
}
