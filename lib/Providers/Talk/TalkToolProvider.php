<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Talk;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCA\Talk\Chat\ChatManager;
use OCA\Talk\Chat\MessageParser;
use OCA\Talk\Chat\Notifier;
use OCA\Talk\Chat\ReactionManager;
use OCA\Talk\Config;
use OCA\Talk\Exceptions\ParticipantNotFoundException;
use OCA\Talk\Exceptions\ReactionAlreadyExistsException;
use OCA\Talk\Exceptions\ReactionNotSupportedException;
use OCA\Talk\Exceptions\ReactionOutOfContextException;
use OCA\Talk\Exceptions\RoomNotFoundException;
use OCA\Talk\Manager;
use OCA\Talk\Model\Attendee;
use OCA\Talk\Model\Message;
use OCA\Talk\Participant;
use OCA\Talk\Room;
use OCA\Talk\RoomPresets\DefaultPreset;
use OCA\Talk\RoomPresets\Forced;
use OCA\Talk\RoomPresets\Parameter;
use OCA\Talk\Service\InvitationService;
use OCA\Talk\Service\ParticipantService;
use OCA\Talk\Service\RoomService;
use OCA\Talk\Webinary;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Comments\IComment;
use OCP\Comments\MessageTooLongException;
use OCP\Comments\NotFoundException;
use OCP\IDateTimeZone;
use OCP\IEmojiHelper;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use OCP\Share\Exceptions\ShareNotFound;

/**
 * Conversations and chat messages from the Talk app (app id spreed).
 *
 * OCP\Talk only creates and deletes conversations, and creates them without Talk's own rules, so
 * this calls Talk's internal OCA\Talk\Manager, Config, Service\ParticipantService,
 * Service\RoomService, Service\InvitationService, RoomPresets\DefaultPreset, RoomPresets\Forced,
 * Chat\ChatManager, Chat\MessageParser, Chat\Notifier and Chat\ReactionManager (written against
 * Talk 24.0.8, checked on 25.0.8).
 * ChatManager checks nothing itself: Talk's InjectionMiddleware and ChatController check
 * participation, read-only rooms, the chat permission, the lobby and who may change a message, so
 * this provider makes the same checks. Chorus builds it only for users with Talk enabled, so these
 * classes are always there when it runs.
 */
class TalkToolProvider implements IToolProvider {
	private const MAX_LENGTH = 32000;
	private const MAX_NAME_LENGTH = 255;
	private const MAX_PARTICIPANTS = 50;
	/**
	 * The types MessageParser gives chat messages, as in Talk's Chat\ChatManager::VERB_*. Literals,
	 * because older Talk versions do not define all of these constants.
	 */
	private const CHAT_MESSAGE_TYPES = ['comment', 'voice-message', 'record-audio', 'record-video', 'private_reply'];
	private const ONE_TO_ONE = 'A one-to-one conversation needs exactly one other user';

	private const TYPES = [
		Room::TYPE_ONE_TO_ONE => 'one-to-one',
		Room::TYPE_ONE_TO_ONE_FORMER => 'one-to-one',
		Room::TYPE_GROUP => 'group',
		Room::TYPE_PUBLIC => 'public',
		Room::TYPE_CHANGELOG => 'changelog',
		Room::TYPE_NOTE_TO_SELF => 'note-to-self',
	];

	public function __construct(
		private Manager $manager,
		private ParticipantService $participants,
		private RoomService $rooms,
		private ChatManager $chat,
		private MessageParser $parser,
		private Notifier $notifier,
		private ReactionManager $reactions,
		private IEmojiHelper $emoji,
		private ITimeFactory $time,
		private IDateTimeZone $dateTimeZone,
		private IFactory $l10n,
		private Config $talkConfig,
		private InvitationService $invitations,
		private DefaultPreset $defaults,
		private Forced $forced,
	) {
	}

	public function getTools(ToolContext $context): array {
		$token = ['type' => 'string', 'minLength' => 1, 'description' => 'Conversation token from spreed_list_conversations.'];
		$messageId = ['type' => 'integer', 'minimum' => 1, 'description' => 'Message id from spreed_list_messages.'];
		$message = ['type' => 'string', 'minLength' => 1, 'maxLength' => self::MAX_LENGTH, 'description' => 'The message, in plain text or Markdown. Mention someone with @ and their user id.'];
		$reaction = ['type' => 'string', 'minLength' => 1, 'maxLength' => 32, 'description' => 'One emoji, for example 👍.'];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];

		return [
			new ToolDefinition(
				'list_conversations', 'List conversations',
				'List the user\'s Talk conversations, most recent activity first, with their unread counts.',
				$object([], []),
				readOnly: true,
				untrusted: ['items[].name'],
			),
			new ToolDefinition(
				'list_messages', 'List messages',
				'List the latest chat messages of a conversation, oldest first. Pass before to page back. Does not mark them read.',
				$object([
					'token' => $token,
					'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'At most this many messages. Default 50.'],
					'before' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only messages older than this message id, for example the first id of the previous page.'],
				], ['token']),
				readOnly: true,
				untrusted: ['items[].message', 'items[].authorName'],
			),
			new ToolDefinition(
				'send_message', 'Send a message', 'Post a message to a conversation as the user.',
				$object(['token' => $token, 'message' => $message, 'replyTo' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the message this one answers.']], ['token', 'message']),
				destructive: false,
				openWorld: true,
				loggedArguments: ['replyTo'],
			),
			new ToolDefinition(
				'mark_as_read', 'Mark a conversation read', 'Mark every message of a conversation read and clear its mention notifications.',
				$object(['token' => $token], ['token']),
				destructive: false,
				idempotent: true,
				openWorld: false,
				untrusted: ['name'],
			),
			new ToolDefinition(
				'edit_message', 'Edit a message',
				'Replace the text of a message. Only its author can, or a moderator outside one-to-one conversations, and only for 24 hours.',
				$object(['token' => $token, 'messageId' => $messageId, 'message' => $message], ['token', 'messageId', 'message']),
				destructive: true, idempotent: true,
				openWorld: true,
				untrusted: ['message', 'authorName'],
				loggedArguments: ['messageId'],
			),
			new ToolDefinition(
				'delete_message', 'Delete a message',
				'Delete a message. Only its author can, or a moderator outside one-to-one conversations. Talk keeps a note that it was deleted.',
				$object(['token' => $token, 'messageId' => $messageId], ['token', 'messageId']),
				destructive: true,
				openWorld: true,
				loggedArguments: ['messageId'],
			),
			new ToolDefinition(
				'add_reaction', 'React to a message',
				'React to a chat message with one emoji, as the user. Reacting again with the same emoji changes nothing. The author is notified.',
				$object(['token' => $token, 'messageId' => $messageId, 'reaction' => $reaction], ['token', 'messageId', 'reaction']),
				destructive: false, idempotent: true,
				openWorld: true,
				untrusted: ['message', 'authorName'],
				loggedArguments: ['messageId'],
			),
			new ToolDefinition(
				'remove_reaction', 'Remove a reaction',
				'Take back the user\'s own emoji reaction to a chat message.',
				$object(['token' => $token, 'messageId' => $messageId, 'reaction' => $reaction], ['token', 'messageId', 'reaction']),
				destructive: false,
				openWorld: true,
				untrusted: ['message', 'authorName'],
				loggedArguments: ['messageId'],
			),
			new ToolDefinition(
				'create_conversation', 'Create a conversation',
				'Start a group conversation with a name and other users, with the user as owner, or open the user\'s one-to-one conversation with one user. Each group call creates a new conversation. Returns the conversation and its token.',
				$object([
					'type' => ['type' => 'string', 'enum' => ['group', 'one-to-one'], 'description' => 'group (the default) or one-to-one.'],
					'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => self::MAX_NAME_LENGTH, 'description' => 'Name of a group conversation. Not used for one-to-one.'],
					'participants' => ['type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1], 'maxItems' => self::MAX_PARTICIPANTS, 'description' => 'User ids to add. Exactly one for one-to-one.'],
				], []),
				destructive: false,
				openWorld: true,
				untrusted: ['name'],
				loggedArguments: ['type', 'participants'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		// Message times are shown in the user's time zone.
		$zone = $this->dateTimeZone->getTimeZone(false, $userId);
		if ($name === 'list_conversations') {
			return $this->listConversations($userId, $zone);
		}
		if ($name === 'create_conversation') {
			return $this->createConversation($context, $arguments, $zone);
		}
		if (!in_array($name, ['list_messages', 'send_message', 'mark_as_read', 'edit_message', 'delete_message', 'add_reaction', 'remove_reaction'], true)) {
			throw new InvalidToolArgumentException('Unknown tool: ' . $name);
		}

		$token = self::string($arguments, 'token');
		if ($token === null || $token === '') {
			throw new InvalidToolArgumentException('Missing required argument: token');
		}
		try {
			$room = $this->manager->getRoomForUserByToken($token, $userId);
			$participant = $this->participants->getParticipant($room, $userId);
		} catch (RoomNotFoundException|ParticipantNotFoundException) {
			throw new InvalidToolArgumentException('Not found: conversation ' . $token);
		}
		if ($room->isFederatedConversation()) {
			// Talk sends calls in a federated conversation through its federation proxy.
			throw new InvalidToolArgumentException('Not supported: federated conversation ' . $token);
		}

		return match ($name) {
			'list_messages' => $this->listMessages($room, $participant, $arguments, $zone),
			'send_message' => $this->sendMessage($room, $participant, $arguments, $zone),
			'mark_as_read' => $this->markAsRead($room, $participant, $userId, $zone),
			'edit_message' => $this->editMessage($room, $participant, $arguments, $zone),
			'delete_message' => $this->deleteMessage($room, $participant, $arguments),
			'add_reaction', 'remove_reaction' => $this->react($room, $participant, $arguments, $name === 'add_reaction', $zone),
		};
	}

	private function listConversations(string $userId, \DateTimeZone $zone): ToolResult {
		$conversations = [];
		foreach ($this->manager->getRoomsForUser($userId) as $room) {
			if ($room->isFederatedConversation() || !isset(self::TYPES[$room->getType()])) {
				continue;
			}
			try {
				$participant = $this->participants->getParticipant($room, $userId);
			} catch (ParticipantNotFoundException) {
				continue;
			}
			$conversations[] = [$room->getLastActivity()?->getTimestamp() ?? 0, $this->conversation($room, $participant, $userId, $zone)];
		}
		usort($conversations, static fn (array $a, array $b): int => [$b[0], $a[1]['token']] <=> [$a[0], $b[1]['token']]);
		return ToolResult::list(array_column($conversations, 1));
	}

	/**
	 * Creates a group conversation or opens a one-to-one one, as Talk's RoomController::createRoom()
	 * does, but checks every participant before anything is created.
	 *
	 * @param array<string, mixed> $arguments
	 */
	private function createConversation(ToolContext $context, array $arguments, \DateTimeZone $zone): ToolResult {
		$user = $context->user;
		$userId = $user->getUID();
		$type = self::string($arguments, 'type') ?? 'group';
		if (!in_array($type, ['group', 'one-to-one'], true)) {
			throw new InvalidToolArgumentException('type must be group or one-to-one');
		}
		$ids = $arguments['participants'] ?? [];
		if (!is_array($ids) || !array_is_list($ids) || array_filter($ids, static fn ($id): bool => !is_string($id) || $id === '') !== []) {
			throw new InvalidToolArgumentException('participants must be a list of user ids');
		}
		if (count($ids) > self::MAX_PARTICIPANTS) {
			throw new InvalidToolArgumentException('participants must have at most ' . self::MAX_PARTICIPANTS . ' items');
		}
		// The user takes part anyway: as owner, or as one side of the one-to-one.
		$ids = array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== $userId)));

		if ($type === 'one-to-one') {
			if (count($ids) !== 1) {
				throw new InvalidToolArgumentException(self::ONE_TO_ONE);
			}
			$target = $this->validUsers($ids, $user)[$ids[0]] ?? null;
			try {
				// Reuses the one-to-one the two users already have. Refuses a user that Nextcloud's
				// sharing rules hide from this one: the same answer as an unknown user.
				$room = $target === null ? null : $this->rooms->createOneToOneConversation($user, $target);
			} catch (RoomNotFoundException|\InvalidArgumentException) {
				$room = null;
			}
			if ($room === null) {
				throw new InvalidToolArgumentException('Not found: user ' . $ids[0]);
			}
		} else {
			$name = trim(self::string($arguments, 'name') ?? '');
			if ($name === '') {
				throw new InvalidToolArgumentException('Missing required argument: name');
			}
			if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
				throw new InvalidToolArgumentException('name must have at most ' . self::MAX_NAME_LENGTH . ' characters');
			}
			if ($this->talkConfig->isNotAllowedToCreateConversations($user)) {
				throw new InvalidToolArgumentException('Not permitted: creating conversations');
			}
			$invitations = $ids === [] ? null : $this->invitations->validateInvitations(['users' => $ids], $user);
			if ($invitations !== null && $invitations->hasInvalidInvitations()) {
				throw new InvalidToolArgumentException('Not found: user ' . ($invitations->getInvalidList()['users'][0] ?? $ids[0]));
			}

			// The admin's defaults for new conversations, then the settings the admin forces.
			$defaults = $this->defaults->getParameters();
			$setting = fn (Parameter $parameter): int => $this->forced->forceParameter($parameter, (int)($defaults[$parameter->value] ?? 0));
			$sip = $setting(Parameter::SIP_ENABLED);
			// As Talk: a default SIP dial-in is dropped for a user who may not enable it, unless forced.
			if ($sip !== Webinary::SIP_DISABLED && $this->forced->getForcedParameter(Parameter::SIP_ENABLED) === null
				&& (!$this->talkConfig->isSIPConfigured() || !$this->talkConfig->canUserEnableSIP($user))) {
				$sip = Webinary::SIP_DISABLED;
			}
			$room = $this->rooms->createConversation(
				type: Room::TYPE_GROUP,
				name: $name,
				owner: $user,
				readOnly: $setting(Parameter::READ_ONLY),
				listable: $setting(Parameter::LISTABLE),
				messageExpiration: $setting(Parameter::MESSAGE_EXPIRATION),
				lobbyState: $setting(Parameter::LOBBY_STATE),
				sipEnabled: $sip,
				permissions: $setting(Parameter::PERMISSIONS),
				recordingConsent: $setting(Parameter::RECORDING_CONSENT),
				mentionPermissions: $setting(Parameter::MENTION_PERMISSIONS),
			);
			if ($invitations !== null) {
				$this->participants->addInvitationList($room, $invitations, $user);
			}
		}
		return ToolResult::data($this->conversation($room, $this->participants->getParticipant($room, $userId), $userId, $zone));
	}

	/**
	 * The users among $ids that exist and are not Talk's bridge bot, by id.
	 *
	 * @param list<string> $ids
	 * @return array<string, IUser>
	 */
	private function validUsers(array $ids, IUser $user): array {
		return $this->invitations->validateInvitations(['users' => $ids], $user)->getUsers();
	}

	/**
	 * @return array{token: string, name: string, type: string, unread: int, unreadMention: bool, lastActivity: ?string, readOnly: bool}
	 */
	private function conversation(Room $room, Participant $participant, string $userId, \DateTimeZone $zone): array {
		$attendee = $participant->getAttendee();
		$lastRead = $attendee->getLastReadMessage();
		// As Talk's RoomFormatter: no query when the last message is the last one read.
		$unread = $lastRead === $room->getLastMessageId() ? 0 : $this->chat->getUnreadCount($room, $lastRead);
		$lastMention = $attendee->getLastMentionMessage();
		return [
			'token' => $room->getToken(),
			'name' => $room->getDisplayName($userId),
			'type' => self::TYPES[$room->getType()] ?? 'group',
			'unread' => $unread,
			'unreadMention' => $unread !== 0 && $lastMention !== 0 && $lastRead < $lastMention,
			'lastActivity' => self::format($room->getLastActivity(), $zone),
			'readOnly' => self::isReadOnly($room),
		];
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function listMessages(Room $room, Participant $participant, array $arguments, \DateTimeZone $zone): ToolResult {
		$limit = $arguments['limit'] ?? 50;
		if (!is_int($limit) || $limit < 1 || $limit > 200) {
			throw new InvalidToolArgumentException('limit must be an integer from 1 to 200');
		}
		$before = isset($arguments['before']) ? self::int($arguments, 'before') : 0;
		$this->checkLobby($room, $participant);

		$l = $this->l10n->get('spreed');
		$now = $this->time->getDateTime();
		$listed = [];
		// getHistory() returns the newest first, from before $before, or the latest when it is 0.
		foreach ($this->chat->getHistory($room, $before, $limit, false) as $comment) {
			$message = $this->parse($room, $participant, $comment, $l);
			$expires = $message->getExpirationDateTime();
			if (($expires !== null && $expires < $now) || !$message->getVisibility() || !in_array($message->getMessageType(), self::CHAT_MESSAGE_TYPES, true)) {
				continue;
			}
			$listed[] = [$message, $comment];
		}
		$mine = $listed === [] ? [] : $this->reactions->getReactionsByActorForMessages($participant, array_map(static fn (array $m): int => (int)$m[1]->getId(), $listed));
		$messages = array_map(static fn (array $m): array => self::fields($m[0], $m[1], $zone, $mine[(int)$m[1]->getId()] ?? []), $listed);
		return ToolResult::list(array_reverse($messages));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function sendMessage(Room $room, Participant $participant, array $arguments, \DateTimeZone $zone): ToolResult {
		$text = self::message($arguments);
		$this->checkWrite($room, $participant);
		$parent = null;
		if (isset($arguments['replyTo'])) {
			$replyTo = self::int($arguments, 'replyTo');
			try {
				$parent = $this->chat->getComment($room, (string)$replyTo);
			} catch (NotFoundException) {
			}
			// As Talk's ChatController: the parent is parsed by Chat\MessageParser and must pass
			// Model\Message::isReplyable(), which also refuses messages by deleted users and
			// other non-replyable actors.
			if ($parent === null || !self::isChatMessage($parent) || !$this->parse($room, $participant, $parent)->isReplyable()) {
				throw new InvalidToolArgumentException('Not found: message ' . $replyTo);
			}
		}

		// As Talk's ChatController: a one-to-one conversation the other user left gets them back.
		$this->participants->ensureOneToOneRoomIsFilled($room);
		$attendee = $participant->getAttendee();
		try {
			$comment = $this->chat->sendMessage(
				$room,
				$participant,
				$attendee->getActorType(),
				$attendee->getActorId(),
				$text,
				$this->time->getDateTime('now', new \DateTimeZone('UTC')),
				$parent,
			);
		} catch (MessageTooLongException) {
			throw self::tooLong();
		}
		return ToolResult::data(self::fields($this->parse($room, $participant, $comment), $comment, $zone, []));
	}

	private function markAsRead(Room $room, Participant $participant, string $userId, \DateTimeZone $zone): ToolResult {
		$this->notifier->markMentionNotificationsRead($room, $userId);
		$last = $room->getLastMessageId();
		$this->participants->updateLastReadMessage($participant, $last === 0 ? ChatManager::UNREAD_FIRST_MESSAGE : $last);
		return ToolResult::data($this->conversation($room, $participant, $userId, $zone));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function editMessage(Room $room, Participant $participant, array $arguments, \DateTimeZone $zone): ToolResult {
		$text = self::message($arguments);
		$this->checkWrite($room, $participant);
		$id = self::int($arguments, 'messageId');
		$comment = $this->changeable($room, $participant, $id);
		if ($room->getType() !== Room::TYPE_NOTE_TO_SELF) {
			$maxAge = $this->time->getDateTime();
			$maxAge->sub(new \DateInterval('P1D'));
			if ($comment->getCreationDateTime() < $maxAge) {
				throw new InvalidToolArgumentException('Too old to edit: message ' . $id);
			}
		}
		try {
			$this->chat->editMessage($room, $comment, $participant, $this->time->getDateTime(), $text);
		} catch (MessageTooLongException) {
			throw self::tooLong();
		} catch (\InvalidArgumentException $e) {
			// Talk edits the caption of a shared file, and refuses any other shared object.
			if ($e->getMessage() === 'object_share') {
				throw new InvalidToolArgumentException('Not a chat message: ' . $id);
			}
			throw $e;
		}
		$comment = $this->chat->getComment($room, (string)$id);
		return ToolResult::data($this->withMine($room, $participant, $comment, $zone));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function deleteMessage(Room $room, Participant $participant, array $arguments): ToolResult {
		$this->checkWrite($room, $participant);
		$id = self::int($arguments, 'messageId');
		$comment = $this->changeable($room, $participant, $id);
		try {
			$this->chat->deleteMessage($room, $comment, $participant, $this->time->getDateTime());
		} catch (ShareNotFound) {
			throw new InvalidToolArgumentException('Not found: message ' . $id);
		}
		return ToolResult::data(['deleted' => $id]);
	}

	/**
	 * Adds or removes the user's reaction. As Talk's ReactionController, which runs
	 * RequireModeratorOrNoLobby, RequirePermission(react) and RequireReadWriteConversation; then
	 * ReactionManager checks the message and the comments manager the emoji.
	 *
	 * @param array<string, mixed> $arguments
	 */
	private function react(Room $room, Participant $participant, array $arguments, bool $add, \DateTimeZone $zone): ToolResult {
		$id = self::int($arguments, 'messageId');
		$reaction = self::string($arguments, 'reaction');
		if ($reaction === null || $reaction === '') {
			throw new InvalidToolArgumentException('Missing required argument: reaction');
		}
		if (self::isReadOnly($room)) {
			throw new InvalidToolArgumentException('Read-only: conversation ' . $room->getToken());
		}
		$this->checkLobby($room, $participant);
		if (!($participant->getPermissions() & Attendee::PERMISSIONS_REACT)) {
			throw new InvalidToolArgumentException('Not permitted: conversation ' . $room->getToken());
		}
		// ChatManager::getComment() only finds messages of this conversation, so a message of
		// another one is not found rather than out of context.
		try {
			$comment = $this->chat->getComment($room, (string)$id);
		} catch (NotFoundException) {
			throw new InvalidToolArgumentException('Not found: message ' . $id);
		}
		if (!self::isChatMessage($comment)) {
			throw new InvalidToolArgumentException('Not a chat message: ' . $id);
		}
		if (!$this->emoji->isValidSingleEmoji($reaction)) {
			throw new InvalidToolArgumentException('Not a single emoji: ' . $reaction);
		}

		$attendee = $participant->getAttendee();
		try {
			if ($add) {
				$this->reactions->addReactionMessage($room, $attendee->getActorType(), $attendee->getActorId(), $attendee->getDisplayName(), $id, $reaction);
			} else {
				$this->reactions->deleteReactionMessage($room, $attendee->getActorType(), $attendee->getActorId(), $attendee->getDisplayName(), $id, $reaction);
			}
		} catch (ReactionAlreadyExistsException) {
			// As Talk: the reaction is there already, so nothing changes.
		} catch (NotFoundException) {
			throw new InvalidToolArgumentException('Not found: reaction ' . $reaction . ' on message ' . $id);
		} catch (ReactionNotSupportedException) {
			throw new InvalidToolArgumentException('Not supported: reactions');
		} catch (ReactionOutOfContextException) {
			throw new InvalidToolArgumentException('Not a chat message: ' . $id);
		}
		$comment = $this->chat->getComment($room, (string)$id);
		return ToolResult::data($this->withMine($room, $participant, $comment, $zone));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function withMine(Room $room, Participant $participant, IComment $comment, \DateTimeZone $zone): array {
		$id = (int)$comment->getId();
		$mine = $this->reactions->getReactionsByActorForMessages($participant, [$id]);
		return self::fields($this->parse($room, $participant, $comment), $comment, $zone, $mine[$id] ?? []);
	}

	/**
	 * The message, if the user may edit or delete it. As Talk's ChatController: the author can,
	 * and a moderator outside one-to-one conversations; only chat messages and shared objects.
	 */
	private function changeable(Room $room, Participant $participant, int $id): IComment {
		try {
			$comment = $this->chat->getComment($room, (string)$id);
		} catch (NotFoundException) {
			throw new InvalidToolArgumentException('Not found: message ' . $id);
		}
		$attendee = $participant->getAttendee();
		$own = $comment->getActorType() === $attendee->getActorType() && $comment->getActorId() === $attendee->getActorId();
		$oneToOne = in_array($room->getType(), [Room::TYPE_ONE_TO_ONE, Room::TYPE_ONE_TO_ONE_FORMER], true);
		if (!$own && (!$participant->hasModeratorPermissions(false) || $oneToOne)) {
			throw new InvalidToolArgumentException('Not permitted: message ' . $id);
		}
		if (!self::isChatMessage($comment)) {
			throw new InvalidToolArgumentException('Not a chat message: ' . $id);
		}
		return $comment;
	}

	/**
	 * As Talk's RequireReadWriteConversation, RequireModeratorOrNoLobby and
	 * RequirePermission(chat), in that order.
	 */
	private function checkWrite(Room $room, Participant $participant): void {
		if (self::isReadOnly($room)) {
			throw new InvalidToolArgumentException('Read-only: conversation ' . $room->getToken());
		}
		$this->checkLobby($room, $participant);
		if (!($participant->getPermissions() & Attendee::PERMISSIONS_CHAT)) {
			throw new InvalidToolArgumentException('Not permitted: conversation ' . $room->getToken());
		}
	}

	/**
	 * As Talk's RequireModeratorOrNoLobby: moderators and users allowed to ignore the lobby pass.
	 */
	private function checkLobby(Room $room, Participant $participant): void {
		if ($participant->hasModeratorPermissions(false) || ($participant->getPermissions() & Attendee::PERMISSIONS_LOBBY_IGNORE)) {
			return;
		}
		$this->rooms->validateLobbyTimer($room);
		if ($room->getLobbyState() !== Webinary::LOBBY_NONE) {
			throw new InvalidToolArgumentException('Not permitted: conversation ' . $room->getToken());
		}
	}

	private function parse(Room $room, Participant $participant, IComment $comment, ?IL10N $l = null): Message {
		$message = $this->parser->createMessage($room, $participant, $comment, $l ?? $this->l10n->get('spreed'));
		$this->parser->parseMessage($message);
		return $message;
	}

	/**
	 * @param list<string> $mine the emoji the user reacted with
	 * @return array{id: int, author: string, authorName: string, message: string, created: ?string, replyTo: ?int, reactions: \stdClass, myReactions: list<string>}
	 */
	private static function fields(Message $message, IComment $comment, \DateTimeZone $zone, array $mine): array {
		// MessageParser leaves placeholders such as {mention-user1} or {file} in the text.
		$replace = [];
		foreach ($message->getMessageParameters() as $key => $parameter) {
			if (is_array($parameter) && is_string($parameter['name'] ?? null)) {
				$replace['{' . $key . '}'] = (str_starts_with((string)$key, 'mention-') ? '@' : '') . $parameter['name'];
			}
		}
		$parent = (int)$comment->getParentId();
		return [
			'id' => (int)$comment->getId(),
			'author' => $message->getActorId(),
			'authorName' => $message->getActorDisplayName(),
			'message' => strtr($message->getMessage(), $replace),
			'created' => self::format($comment->getCreationDateTime(), $zone),
			'replyTo' => $parent > 0 ? $parent : null,
			// An object even when empty, as Talk's own API returns it.
			'reactions' => (object)$comment->getReactions(),
			'myReactions' => array_values($mine),
		];
	}

	private static function isChatMessage(IComment $comment): bool {
		return in_array($comment->getVerb(), [ChatManager::VERB_MESSAGE, ChatManager::VERB_OBJECT_SHARED], true);
	}

	private static function isReadOnly(Room $room): bool {
		return $room->getReadOnly() === Room::READ_ONLY || $room->getType() === Room::TYPE_CHANGELOG;
	}

	private static function tooLong(): InvalidToolArgumentException {
		return new InvalidToolArgumentException('message must be at most ' . self::MAX_LENGTH . ' characters');
	}

	private static function format(?DateTimeInterface $time, \DateTimeZone $zone): ?string {
		return $time === null ? null : DateTimeImmutable::createFromInterface($time)->setTimezone($zone)->format('c');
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
}
