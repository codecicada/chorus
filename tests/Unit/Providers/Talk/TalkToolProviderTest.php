<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Talk;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\Talk\TalkToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCA\Talk\Chat\ChatManager;
use OCA\Talk\Chat\MessageParser;
use OCA\Talk\Chat\Notifier;
use OCA\Talk\Chat\ReactionManager;
use OCA\Talk\Config;
use OCA\Talk\Exceptions\ParticipantNotFoundException;
use OCA\Talk\Exceptions\ReactionAlreadyExistsException;
use OCA\Talk\Exceptions\ReactionNotSupportedException;
use OCA\Talk\Exceptions\RoomNotFoundException;
use OCA\Talk\Manager;
use OCA\Talk\Model\Attendee;
use OCA\Talk\Model\InvitationList;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TalkToolProviderTest extends TestCase {
	private const NOW = '2026-12-01T12:00:00+00:00';

	private Manager&MockObject $manager;
	private ParticipantService&MockObject $participants;
	private RoomService&MockObject $rooms;
	private ChatManager&MockObject $chat;
	private MessageParser&MockObject $parser;
	private Notifier&MockObject $notifier;
	private ReactionManager&MockObject $reactions;
	private Config&MockObject $talkConfig;
	private InvitationService&MockObject $invitations;
	private DefaultPreset&MockObject $defaults;
	private Forced&MockObject $forced;
	private IUser&MockObject $alice;
	private TalkToolProvider $provider;
	private ToolContext $context;
	private string $userZone = 'UTC';
	/** @var array<string, Message> parsed message by comment id */
	private array $messages = [];

	protected function setUp(): void {
		$this->manager = $this->createMock(Manager::class);
		$this->participants = $this->createMock(ParticipantService::class);
		$this->rooms = $this->createMock(RoomService::class);
		$this->chat = $this->createMock(ChatManager::class);
		$this->parser = $this->createMock(MessageParser::class);
		$this->parser->method('createMessage')->willReturnCallback(fn (Room $room, ?Participant $participant, IComment $comment): Message => $this->messages[$comment->getId()]);
		$this->notifier = $this->createMock(Notifier::class);
		$this->reactions = $this->createMock(ReactionManager::class);
		$emoji = $this->createMock(IEmojiHelper::class);
		$emoji->method('isValidSingleEmoji')->willReturnCallback(static fn (string $s): bool => in_array($s, ['👍', '🎉'], true));
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): \DateTime => new \DateTime(self::NOW));
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturnCallback(fn ($timestamp, ?string $userId): \DateTimeZone => new \DateTimeZone($userId === 'alice' ? $this->userZone : 'UTC'));
		$l10n = $this->createMock(IFactory::class);
		$l10n->method('get')->willReturn($this->createMock(IL10N::class));
		$this->talkConfig = $this->createMock(Config::class);
		$this->invitations = $this->createMock(InvitationService::class);
		$this->defaults = $this->createMock(DefaultPreset::class);
		$this->forced = $this->createMock(Forced::class);
		$this->alice = $this->createMock(IUser::class);
		$this->alice->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($this->alice);
		$this->provider = new TalkToolProvider($this->manager, $this->participants, $this->rooms, $this->chat, $this->parser, $this->notifier, $this->reactions, $emoji, $time, $zone, $l10n, $this->talkConfig, $this->invitations, $this->defaults, $this->forced);
	}

	private function room(string $token = 'abc', int $type = Room::TYPE_GROUP, string $name = 'Team', int $readOnly = Room::READ_WRITE, int $lobby = Webinary::LOBBY_NONE, bool $federated = false, int $lastMessageId = 9, ?string $lastActivity = null): Room&MockObject {
		$room = $this->createMock(Room::class);
		$room->method('getToken')->willReturn($token);
		$room->method('getType')->willReturn($type);
		$room->method('getDisplayName')->willReturn($name);
		$room->method('getReadOnly')->willReturn($readOnly);
		$room->method('getLobbyState')->willReturn($lobby);
		$room->method('isFederatedConversation')->willReturn($federated);
		$room->method('getLastMessageId')->willReturn($lastMessageId);
		$room->method('getLastActivity')->willReturn($lastActivity === null ? null : new \DateTime($lastActivity));
		return $room;
	}

	private function participant(bool $moderator = false, int $permissions = Attendee::PERMISSIONS_CHAT, int $lastRead = 9, int $lastMention = 0): Participant&MockObject {
		$attendee = $this->createMock(Attendee::class);
		$attendee->method('getActorType')->willReturn(Attendee::ACTOR_USERS);
		$attendee->method('getActorId')->willReturn('alice');
		$attendee->method('getDisplayName')->willReturn('Alice');
		$attendee->method('getLastReadMessage')->willReturn($lastRead);
		$attendee->method('getLastMentionMessage')->willReturn($lastMention);
		$participant = $this->createMock(Participant::class);
		$participant->method('getAttendee')->willReturn($attendee);
		$participant->method('hasModeratorPermissions')->willReturn($moderator);
		$participant->method('getPermissions')->willReturn($permissions);
		return $participant;
	}

	/**
	 * A chat message as Talk stores it, and as MessageParser gives it back.
	 *
	 * @param array<string, array<string, mixed>> $parameters
	 */
	private function comment(int $id, string $text = 'Hello', string $author = 'alice', string $verb = ChatManager::VERB_MESSAGE, int $parent = 0, string $created = '2026-12-01T11:00:00+00:00', string $type = 'comment', bool $visible = true, ?string $expires = null, array $parameters = [], string $actorType = Attendee::ACTOR_USERS, bool $replyable = true, array $reactions = []): IComment&MockObject {
		$comment = $this->createMock(IComment::class);
		$comment->method('getId')->willReturn((string)$id);
		$comment->method('getActorType')->willReturn($actorType);
		$comment->method('getActorId')->willReturn($author);
		$comment->method('getVerb')->willReturn($verb);
		$comment->method('getParentId')->willReturn((string)$parent);
		$comment->method('getCreationDateTime')->willReturn(new \DateTime($created));
		$comment->method('getReactions')->willReturn($reactions);
		$message = $this->createMock(Message::class);
		$message->method('getComment')->willReturn($comment);
		$message->method('getMessage')->willReturn($text);
		$message->method('getMessageParameters')->willReturn($parameters);
		$message->method('getMessageType')->willReturn($type);
		$message->method('getVisibility')->willReturn($visible);
		$message->method('getExpirationDateTime')->willReturn($expires === null ? null : new \DateTime($expires));
		$message->method('getActorType')->willReturn($actorType);
		$message->method('getActorId')->willReturn($author);
		$message->method('getActorDisplayName')->willReturn(ucfirst($author));
		$message->method('isReplyable')->willReturn($replyable);
		$this->messages[(string)$id] = $message;
		return $comment;
	}

	private function open(Room $room, ?Participant $participant = null): Participant {
		$participant ??= $this->participant();
		$this->manager->method('getRoomForUserByToken')->with($room->getToken(), 'alice')->willReturn($room);
		$this->participants->method('getParticipant')->with($room, 'alice')->willReturn($participant);
		return $participant;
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

	public function testPublishesMessageAndReactionToolsWithHonestHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive, $tool->idempotent];
		}
		$this->assertSame([
			'list_conversations' => [true, false, false],
			'list_messages' => [true, false, false],
			'send_message' => [false, false, false],
			'mark_as_read' => [false, false, true],
			'edit_message' => [false, true, true],
			'delete_message' => [false, true, false],
			'add_reaction' => [false, false, true],
			'remove_reaction' => [false, false, false],
			'create_conversation' => [false, false, false],
		], $hints);
		foreach ($this->provider->getTools($this->context) as $tool) {
			if (str_ends_with($tool->name, '_reaction') || $tool->name === 'create_conversation') {
				$this->assertTrue($tool->openWorld, $tool->name);
			}
		}
	}

	public function testAWriteGrantAllowsReadingSendingAndMarkingRead(): void {
		$allowed = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if (Level::Write->allows(Level::forTool($tool))) {
				$allowed[] = $tool->name;
			}
		}
		$this->assertSame(['list_conversations', 'list_messages', 'send_message', 'mark_as_read', 'add_reaction', 'remove_reaction', 'create_conversation'], $allowed);
	}

	/**
	 * Talk's checked invitations: user ids in $valid exist, the others do not.
	 *
	 * @param list<string> $valid
	 * @param list<string> $invalid
	 */
	private function invitations(array $valid, array $invalid = []): InvitationList {
		$users = [];
		foreach ($valid as $id) {
			$users[$id] = $this->createMock(IUser::class);
			$users[$id]->method('getUID')->willReturn($id);
		}
		$list = new InvitationList();
		$list->setUserResults($users, $invalid);
		$this->invitations->method('validateInvitations')->willReturnCallback(function (array $participants, IUser $user) use ($list, $valid, $invalid): InvitationList {
			$this->assertSame(['users' => array_merge($valid, $invalid)], $participants);
			$this->assertSame($this->alice, $user);
			return $list;
		});
		return $list;
	}

	/**
	 * Creates a group conversation and returns the arguments Talk's RoomService got.
	 *
	 * @param array<string, int> $defaults admin defaults by parameter
	 * @param array<string, int> $forced forced settings by parameter
	 * @return array{array<string, mixed>, array<string, mixed>}
	 */
	private function createGroup(array $defaults = [], array $forced = [], bool $sipAllowed = false): array {
		$this->defaults->method('getParameters')->willReturn(array_merge([
			'roomType' => Room::TYPE_GROUP, 'readOnly' => 0, 'listable' => 0, 'messageExpiration' => 0, 'lobbyState' => 0,
			'sipEnabled' => 0, 'permissions' => 0, 'recordingConsent' => 0, 'mentionPermissions' => 0,
		], $defaults));
		$this->forced->method('forceParameter')->willReturnCallback(static fn (Parameter $p, int $input): int => $forced[$p->value] ?? $input);
		$this->forced->method('getForcedParameter')->willReturnCallback(static fn (Parameter $p): ?int => $forced[$p->value] ?? null);
		$this->talkConfig->method('isSIPConfigured')->willReturn($sipAllowed);
		$this->talkConfig->method('canUserEnableSIP')->willReturn($sipAllowed);
		$list = $this->invitations(['bob']);
		$room = $this->room('launch', name: 'Launch');
		$created = [];
		// Talk's RoomService::createConversation() parameters, by name.
		$this->rooms->expects($this->once())->method('createConversation')->willReturnCallback(function (int $type, string $name, ?IUser $owner = null, string $objectType = '', string $objectId = '', string $password = '', int $readOnly = 0, int $listable = 0, int $messageExpiration = 0, int $lobbyState = 0, ?int $lobbyTimer = null, int $sipEnabled = 0, int $permissions = 0, int $recordingConsent = 0, int $mentionPermissions = 0) use ($room, &$created): Room {
			$created = compact('type', 'name', 'owner', 'objectType', 'objectId', 'password', 'readOnly', 'listable', 'messageExpiration', 'lobbyState', 'lobbyTimer', 'sipEnabled', 'permissions', 'recordingConsent', 'mentionPermissions');
			return $room;
		});
		$this->participants->expects($this->once())->method('addInvitationList')->with($room, $list, $this->alice);
		$this->participants->method('getParticipant')->with($room, 'alice')->willReturn($this->participant());
		$result = $this->call('create_conversation', ['name' => ' Launch ', 'participants' => ['alice', 'bob', 'bob']]);
		return [$created, $result];
	}

	public function testCreateAGroupConversation(): void {
		[$created, $result] = $this->createGroup(['listable' => 1, 'sipEnabled' => 1], ['messageExpiration' => 3600]);

		$this->assertSame(['token' => 'launch', 'name' => 'Launch', 'type' => 'group', 'unread' => 0, 'unreadMention' => false, 'lastActivity' => null, 'readOnly' => false], $result['structuredContent']);
		$this->assertSame([
			'type' => Room::TYPE_GROUP, 'name' => 'Launch', 'owner' => $this->alice, 'objectType' => '', 'objectId' => '', 'password' => '',
			'readOnly' => 0, 'listable' => 1, 'messageExpiration' => 3600, 'lobbyState' => 0, 'lobbyTimer' => null,
			'sipEnabled' => 0, 'permissions' => 0, 'recordingConsent' => 0, 'mentionPermissions' => 0,
		], $created);
	}

	public function testSipFollowsTheAdminDefaultWhenTheUserMayEnableIt(): void {
		[$created] = $this->createGroup(['sipEnabled' => 1], sipAllowed: true);
		$this->assertSame(1, $created['sipEnabled']);
	}

	public function testAGroupConversationNeedsAName(): void {
		$this->rooms->expects($this->never())->method('createConversation');
		$this->assertRefused('Missing required argument: name', 'create_conversation', ['participants' => ['bob']]);
		$this->assertRefused('Missing required argument: name', 'create_conversation', ['name' => '   ']);
		$this->assertRefused('name must have at most 255 characters', 'create_conversation', ['name' => str_repeat('é', 256)]);
	}

	public function testUnknownParticipant(): void {
		$this->invitations(['bob'], ['nosuchuser']);
		$this->rooms->expects($this->never())->method('createConversation');
		$this->assertRefused('Not found: user nosuchuser', 'create_conversation', ['name' => 'Launch', 'participants' => ['bob', 'nosuchuser']]);
	}

	public function testCreationRestrictedToAGroup(): void {
		$this->talkConfig->method('isNotAllowedToCreateConversations')->with($this->alice)->willReturn(true);
		$this->rooms->expects($this->never())->method('createConversation');
		$this->assertRefused('Not permitted: creating conversations', 'create_conversation', ['name' => 'Launch']);
	}

	public function testOpenAOneToOneConversation(): void {
		$list = $this->invitations(['bob']);
		$room = $this->room('dm', Room::TYPE_ONE_TO_ONE, 'Bob');
		$this->rooms->expects($this->never())->method('createConversation');
		$this->rooms->expects($this->exactly(2))->method('createOneToOneConversation')->with($this->alice, $list->getUsers()['bob'])->willReturn($room);
		$this->participants->method('getParticipant')->with($room, 'alice')->willReturn($this->participant());

		foreach ([1, 2] as $_) {
			$result = $this->call('create_conversation', ['type' => 'one-to-one', 'participants' => ['bob'], 'name' => 'ignored']);
			$this->assertSame(['dm', 'Bob', 'one-to-one'], [$result['structuredContent']['token'], $result['structuredContent']['name'], $result['structuredContent']['type']]);
		}
	}

	/** @return iterable<string, array{list<string>}> */
	public static function notOneOtherUser(): iterable {
		yield 'nobody' => [[]];
		yield 'only the user' => [['alice']];
		yield 'two users' => [['bob', 'carol']];
	}

	/**
	 * @param list<string> $participants
	 */
	#[DataProvider('notOneOtherUser')]
	public function testAOneToOneNeedsExactlyOneOtherUser(array $participants): void {
		$this->rooms->expects($this->never())->method('createOneToOneConversation');
		$this->assertRefused('A one-to-one conversation needs exactly one other user', 'create_conversation', ['type' => 'one-to-one', 'participants' => $participants]);
	}

	public function testAOneToOneWithAHiddenOrUnknownUser(): void {
		$this->invitations(['bob']);
		$this->rooms->method('createOneToOneConversation')->willThrowException(new RoomNotFoundException());
		$this->assertRefused('Not found: user bob', 'create_conversation', ['type' => 'one-to-one', 'participants' => ['bob']]);
	}

	public function testMessageToolsRequireAToken(): void {
		$this->assertRefused('Missing required argument: token', 'list_messages', []);
	}

	public function testListConversationsNewestActivityFirstWithoutFederatedOnes(): void {
		$this->userZone = 'America/New_York';
		$team = $this->room('team', name: 'Team', lastMessageId: 9, lastActivity: '2026-12-01T10:00:00+00:00');
		$bob = $this->room('bob', Room::TYPE_ONE_TO_ONE_FORMER, 'Bob', readOnly: Room::READ_ONLY, lastMessageId: 4, lastActivity: '2026-12-01T11:00:00+00:00');
		$news = $this->room('news', Room::TYPE_CHANGELOG, 'Talk updates', lastMessageId: 0);
		$remote = $this->room('remote', federated: true);
		$this->manager->method('getRoomsForUser')->with('alice')->willReturn([$team, $news, $remote, $bob]);
		$this->participants->method('getParticipant')->willReturnCallback(fn (Room $room): Participant => match ($room) {
			$team => $this->participant(lastRead: 7, lastMention: 8),
			$bob => $this->participant(lastRead: 4),
			$news => $this->participant(lastRead: 0),
		});
		$this->chat->method('getUnreadCount')->willReturnCallback(static fn (Room $room, int $lastRead): int => $room === $team && $lastRead === 7 ? 2 : 0);

		$this->assertSame(['items' => [
			['token' => 'bob', 'name' => 'Bob', 'type' => 'one-to-one', 'unread' => 0, 'unreadMention' => false, 'lastActivity' => '2026-12-01T06:00:00-05:00', 'readOnly' => true],
			['token' => 'team', 'name' => 'Team', 'type' => 'group', 'unread' => 2, 'unreadMention' => true, 'lastActivity' => '2026-12-01T05:00:00-05:00', 'readOnly' => false],
			['token' => 'news', 'name' => 'Talk updates', 'type' => 'changelog', 'unread' => 0, 'unreadMention' => false, 'lastActivity' => null, 'readOnly' => true],
		]], $this->call('list_conversations')['structuredContent']);
	}

	public function testListConversationsSkipsARoomTheUserLeft(): void {
		$this->manager->method('getRoomsForUser')->willReturn([$this->room()]);
		$this->participants->method('getParticipant')->willThrowException(new ParticipantNotFoundException());
		$this->assertSame(['items' => []], $this->call('list_conversations')['structuredContent']);
	}

	public function testUnknownConversation(): void {
		$this->manager->method('getRoomForUserByToken')->willThrowException(new RoomNotFoundException());
		$this->assertRefused('Not found: conversation nosuchroom', 'list_messages', ['token' => 'nosuchroom']);
	}

	public function testConversationTheUserIsNotIn(): void {
		$this->manager->method('getRoomForUserByToken')->willReturn($this->room('open', Room::TYPE_PUBLIC));
		$this->participants->method('getParticipant')->willThrowException(new ParticipantNotFoundException());
		$this->assertRefused('Not found: conversation open', 'send_message', ['token' => 'open', 'message' => 'Hi']);
	}

	public function testFederatedConversation(): void {
		$this->open($this->room('remote', federated: true));
		$this->assertRefused('Not supported: federated conversation remote', 'list_messages', ['token' => 'remote']);
	}

	public function testListMessagesOldestFirstWithChatMessagesOnly(): void {
		$this->userZone = 'America/New_York';
		$this->open($this->room());
		$this->chat->expects($this->once())->method('getHistory')->with($this->anything(), 0, 50, false)->willReturn([
			$this->comment(5, 'Hi {mention-user1}, see {file}', 'bob', parent: 1, created: '2026-12-01T11:30:00+00:00', parameters: [
				'mention-user1' => ['type' => 'user', 'id' => 'alice', 'name' => 'Alice'],
				'file' => ['type' => 'file', 'id' => '42', 'name' => 'plan.md'],
			]),
			$this->comment(4, 'gone', type: 'comment_deleted'),
			$this->comment(3, 'expired', expires: '2026-12-01T11:59:00+00:00'),
			$this->comment(2, 'Bob joined', 'bob', type: 'system'),
			$this->comment(1, 'Hello', created: '2026-12-01T11:00:00+00:00'),
		]);
		$this->participants->expects($this->never())->method('updateLastReadMessage');

		$this->assertEquals(['items' => [
			['id' => 1, 'author' => 'alice', 'authorName' => 'Alice', 'message' => 'Hello', 'created' => '2026-12-01T06:00:00-05:00', 'replyTo' => null, 'reactions' => new \stdClass(), 'myReactions' => []],
			['id' => 5, 'author' => 'bob', 'authorName' => 'Bob', 'message' => 'Hi @Alice, see plan.md', 'created' => '2026-12-01T06:30:00-05:00', 'replyTo' => 1, 'reactions' => new \stdClass(), 'myReactions' => []],
		]], $this->call('list_messages', ['token' => 'abc'])['structuredContent']);
	}

	public function testListMessagesListsVoiceMessagesRecordingsAndPrivateReplies(): void {
		$this->open($this->room());
		$file = static fn (string $name): array => ['file' => ['type' => 'file', 'id' => '42', 'name' => $name]];
		$this->chat->method('getHistory')->willReturn([
			$this->comment(5, 'Just for you', verb: 'private_reply', parent: 1, type: 'private_reply'),
			$this->comment(4, 'hidden', verb: 'private_reply', type: 'private_reply', visible: false),
			$this->comment(3, '{file}', verb: ChatManager::VERB_OBJECT_SHARED, type: 'record-video', parameters: $file('call.webm')),
			$this->comment(2, '{file}', verb: ChatManager::VERB_OBJECT_SHARED, type: 'record-audio', parameters: $file('call.ogg')),
			$this->comment(1, '{file}', verb: ChatManager::VERB_OBJECT_SHARED, type: 'voice-message', parameters: $file('voice.mp3')),
		]);

		$items = $this->call('list_messages', ['token' => 'abc'])['structuredContent']['items'];
		$this->assertSame([1 => 'voice.mp3', 2 => 'call.ogg', 3 => 'call.webm', 5 => 'Just for you'], array_column($items, 'message', 'id'));
	}

	public function testListMessagesPagesBack(): void {
		$this->open($this->room());
		$this->chat->expects($this->once())->method('getHistory')->with($this->anything(), 42, 10, false)->willReturn([]);
		$this->assertSame(['items' => []], $this->call('list_messages', ['token' => 'abc', 'before' => 42, 'limit' => 10])['structuredContent']);
	}

	public function testListMessagesRefusesABadLimit(): void {
		$this->open($this->room());
		$this->assertRefused('limit must be an integer from 1 to 200', 'list_messages', ['token' => 'abc', 'limit' => 0]);
	}

	public function testTheLobbyBlocksReading(): void {
		$room = $this->room(lobby: Webinary::LOBBY_NON_MODERATORS);
		$this->open($room);
		$this->rooms->expects($this->once())->method('validateLobbyTimer')->with($room);
		$this->assertRefused('Not permitted: conversation abc', 'list_messages', ['token' => 'abc']);
	}

	public function testModeratorsAndLobbyIgnoreSkipTheLobby(): void {
		$this->open($this->room(lobby: Webinary::LOBBY_NON_MODERATORS), $this->participant(permissions: Attendee::PERMISSIONS_CHAT | Attendee::PERMISSIONS_LOBBY_IGNORE));
		$this->chat->method('getHistory')->willReturn([]);
		$this->assertSame(['items' => []], $this->call('list_messages', ['token' => 'abc'])['structuredContent']);
	}

	public function testSendMessage(): void {
		$room = $this->room();
		$participant = $this->open($room);
		$this->participants->expects($this->once())->method('ensureOneToOneRoomIsFilled')->with($room);
		$this->chat->expects($this->once())->method('sendMessage')
			->with($room, $participant, Attendee::ACTOR_USERS, 'alice', 'Hello from Chorus', $this->isInstanceOf(\DateTime::class), null)
			->willReturn($this->comment(10, 'Hello from Chorus'));
		$this->assertEquals(
			['id' => 10, 'author' => 'alice', 'authorName' => 'Alice', 'message' => 'Hello from Chorus', 'created' => '2026-12-01T11:00:00+00:00', 'replyTo' => null, 'reactions' => new \stdClass(), 'myReactions' => []],
			$this->call('send_message', ['token' => 'abc', 'message' => 'Hello from Chorus'])['structuredContent'],
		);
	}

	public function testReplyToAMessage(): void {
		$room = $this->room();
		$this->open($room);
		$parent = $this->comment(7, 'Can you check?', 'bob');
		$this->chat->method('getComment')->with($room, '7')->willReturn($parent);
		$this->chat->expects($this->once())->method('sendMessage')
			->with($room, $this->anything(), $this->anything(), $this->anything(), 'Done', $this->anything(), $parent)
			->willReturn($this->comment(11, 'Done', parent: 7));
		$this->assertSame(7, $this->call('send_message', ['token' => 'abc', 'message' => 'Done', 'replyTo' => 7])['structuredContent']['replyTo']);
	}

	public function testReplyToSomethingThatIsNotAChatMessage(): void {
		$this->open($this->room());
		$this->chat->method('getComment')->willReturnCallback(fn (Room $room, string $id): IComment => $id === '7'
			? $this->comment(7, 'Bob joined', verb: 'system')
			: throw new NotFoundException());
		$this->chat->expects($this->never())->method('sendMessage');
		$this->assertRefused('Not found: message 7', 'send_message', ['token' => 'abc', 'message' => 'Done', 'replyTo' => 7]);
		$this->assertRefused('Not found: message 8', 'send_message', ['token' => 'abc', 'message' => 'Done', 'replyTo' => 8]);
	}

	public function testReplyToAMessageTalkWouldNotLetYouReplyTo(): void {
		$this->open($this->room());
		// Talk keeps the verb of a deleted user's message but no longer lets anyone reply to it.
		$this->chat->method('getComment')->willReturn($this->comment(7, 'Old news', 'deleted_users', actorType: 'deleted_users', replyable: false));
		$this->chat->expects($this->never())->method('sendMessage');
		$this->assertRefused('Not found: message 7', 'send_message', ['token' => 'abc', 'message' => 'Done', 'replyTo' => 7]);
	}

	public function testSendRefusesAnEmptyOrTooLongMessage(): void {
		$this->open($this->room());
		$this->assertRefused('message must not be empty', 'send_message', ['token' => 'abc', 'message' => '  ']);
		$this->chat->method('sendMessage')->willThrowException(new MessageTooLongException());
		$this->assertRefused('message must be at most 32000 characters', 'send_message', ['token' => 'abc', 'message' => 'long']);
	}

	public function testReadOnlyAndChangelogConversations(): void {
		$this->manager->method('getRoomForUserByToken')->willReturnCallback(fn (string $token): Room => $token === 'locked'
			? $this->room('locked', readOnly: Room::READ_ONLY)
			: $this->room('news', Room::TYPE_CHANGELOG));
		$this->participants->method('getParticipant')->willReturn($this->participant());
		$this->chat->expects($this->never())->method('sendMessage');
		$this->assertRefused('Read-only: conversation locked', 'send_message', ['token' => 'locked', 'message' => 'Hi']);
		$this->assertRefused('Read-only: conversation news', 'send_message', ['token' => 'news', 'message' => 'Hi']);
		$this->assertRefused('Read-only: conversation locked', 'edit_message', ['token' => 'locked', 'messageId' => 5, 'message' => 'Hi']);
		$this->assertRefused('Read-only: conversation locked', 'delete_message', ['token' => 'locked', 'messageId' => 5]);
	}

	public function testWithoutTheChatPermission(): void {
		$this->open($this->room(), $this->participant(permissions: 0));
		$this->chat->expects($this->never())->method('sendMessage');
		$this->assertRefused('Not permitted: conversation abc', 'send_message', ['token' => 'abc', 'message' => 'Hi']);
	}

	public function testMarkAsRead(): void {
		$room = $this->room(lastMessageId: 9);
		$participant = $this->open($room);
		$this->notifier->expects($this->once())->method('markMentionNotificationsRead')->with($room, 'alice');
		$this->participants->expects($this->once())->method('updateLastReadMessage')->with($participant, 9);
		$result = $this->call('mark_as_read', ['token' => 'abc'])['structuredContent'];
		$this->assertSame(['abc', 0], [$result['token'], $result['unread']]);
	}

	public function testMarkAnEmptyConversationAsRead(): void {
		$this->open($this->room(lastMessageId: 0));
		$this->participants->expects($this->once())->method('updateLastReadMessage')->with($this->anything(), ChatManager::UNREAD_FIRST_MESSAGE);
		$this->call('mark_as_read', ['token' => 'abc']);
	}

	public function testEditOwnMessage(): void {
		$room = $this->room();
		$participant = $this->open($room);
		$before = $this->comment(5, 'Hello');
		$this->chat->method('getComment')->with($room, '5')->willReturnOnConsecutiveCalls($before, $this->comment(5, 'Hello again'));
		$this->chat->expects($this->once())->method('editMessage')->with($room, $before, $participant, $this->isInstanceOf(\DateTime::class), 'Hello again')->willReturn($this->comment(12, 'system'));
		$this->assertSame('Hello again', $this->call('edit_message', ['token' => 'abc', 'messageId' => 5, 'message' => 'Hello again'])['structuredContent']['message']);
	}

	public function testAModeratorChangesOthersMessagesOnlyOutsideOneToOne(): void {
		$this->manager->method('getRoomForUserByToken')->willReturnCallback(fn (string $token): Room => $this->room($token, $token === 'bob' ? Room::TYPE_ONE_TO_ONE : Room::TYPE_GROUP));
		$this->participants->method('getParticipant')->willReturnCallback(fn (Room $room): Participant => $this->participant(moderator: $room->getToken() !== 'plain'));
		$this->chat->method('getComment')->willReturnCallback(fn (): IComment => $this->comment(5, 'Hi', 'bob'));
		$this->chat->expects($this->once())->method('deleteMessage')->willReturn($this->comment(12, 'system'));
		$this->assertSame(['deleted' => 5], $this->call('delete_message', ['token' => 'team', 'messageId' => 5])['structuredContent']);
		$this->assertRefused('Not permitted: message 5', 'delete_message', ['token' => 'bob', 'messageId' => 5]);
		$this->assertRefused('Not permitted: message 5', 'delete_message', ['token' => 'plain', 'messageId' => 5]);
	}

	public function testSystemAndDeletedMessagesCannotBeChanged(): void {
		$this->open($this->room());
		$this->chat->method('getComment')->willReturnCallback(fn (Room $room, string $id): IComment => $this->comment((int)$id, 'x', verb: $id === '5' ? 'system' : ChatManager::VERB_MESSAGE_DELETED));
		$this->assertRefused('Not a chat message: 5', 'edit_message', ['token' => 'abc', 'messageId' => 5, 'message' => 'Hi']);
		$this->assertRefused('Not a chat message: 6', 'delete_message', ['token' => 'abc', 'messageId' => 6]);
	}

	public function testOnlyACaptionOfASharedFileCanBeEdited(): void {
		$this->open($this->room());
		$this->chat->method('getComment')->willReturn($this->comment(5, '{object}', verb: ChatManager::VERB_OBJECT_SHARED));
		$this->chat->method('editMessage')->willThrowException(new \InvalidArgumentException('object_share'));
		$this->assertRefused('Not a chat message: 5', 'edit_message', ['token' => 'abc', 'messageId' => 5, 'message' => 'Hi']);
	}

	public function testMessagesOlderThanADayCannotBeEditedOutsideNoteToSelf(): void {
		$this->manager->method('getRoomForUserByToken')->willReturnCallback(fn (string $token): Room => $this->room($token, $token === 'notes' ? Room::TYPE_NOTE_TO_SELF : Room::TYPE_GROUP));
		$this->participants->method('getParticipant')->willReturn($this->participant());
		$this->chat->method('getComment')->willReturnCallback(fn (): IComment => $this->comment(5, 'Old', created: '2026-11-30T11:59:00+00:00'));
		$this->chat->expects($this->once())->method('editMessage')->willReturn($this->comment(12, 'system'));
		$this->assertRefused('Too old to edit: message 5', 'edit_message', ['token' => 'team', 'messageId' => 5, 'message' => 'New']);
		$this->call('edit_message', ['token' => 'notes', 'messageId' => 5, 'message' => 'New']);
	}

	public function testDeleteHasNoAgeLimit(): void {
		$room = $this->room();
		$participant = $this->open($room);
		$old = $this->comment(5, 'Old', created: '2026-01-01T00:00:00+00:00');
		$this->chat->method('getComment')->willReturn($old);
		$this->chat->expects($this->once())->method('deleteMessage')->with($room, $old, $participant, $this->isInstanceOf(\DateTime::class))->willReturn($this->comment(12, 'system'));
		$this->assertSame(['deleted' => 5], $this->call('delete_message', ['token' => 'abc', 'messageId' => 5])['structuredContent']);
	}

	public function testUnknownMessage(): void {
		$this->open($this->room());
		$this->chat->method('getComment')->willThrowException(new NotFoundException());
		$this->assertRefused('Not found: message 5', 'delete_message', ['token' => 'abc', 'messageId' => 5]);
		$this->assertRefused('Not found: message 5', 'edit_message', ['token' => 'abc', 'messageId' => 5, 'message' => 'Hi']);
	}

	public function testDeletingASharedFileThatIsGone(): void {
		$this->open($this->room());
		$this->chat->method('getComment')->willReturn($this->comment(5, '{file}', verb: ChatManager::VERB_OBJECT_SHARED));
		$this->chat->method('deleteMessage')->willThrowException(new ShareNotFound());
		$this->assertRefused('Not found: message 5', 'delete_message', ['token' => 'abc', 'messageId' => 5]);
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
			'list_conversations' => [false, ['items[].name']],
			'list_messages' => [false, ['items[].message', 'items[].authorName']],
			'send_message' => [true, []],
			'mark_as_read' => [false, ['name']],
			'edit_message' => [true, ['message', 'authorName']],
			'delete_message' => [true, []],
			'add_reaction' => [true, ['message', 'authorName']],
			'remove_reaction' => [true, ['message', 'authorName']],
			'create_conversation' => [true, ['name']],
		], $marks);
	}

	private function reacting(?Room $room = null, int $permissions = Attendee::PERMISSIONS_CHAT | Attendee::PERMISSIONS_REACT, bool $moderator = false): Participant {
		return $this->open($room ?? $this->room(), $this->participant($moderator, $permissions));
	}

	public function testListMessagesShowsReactions(): void {
		$participant = $this->open($this->room());
		$this->chat->method('getHistory')->willReturn([
			$this->comment(5, 'Ship it', 'bob', reactions: ['👍' => 2, '🎉' => 1]),
			$this->comment(4, 'Hello'),
		]);
		$this->reactions->expects($this->once())->method('getReactionsByActorForMessages')
			->with($participant, [5, 4])->willReturn([5 => ['👍']]);

		$items = $this->call('list_messages', ['token' => 'abc'])['structuredContent']['items'];
		$this->assertEquals([new \stdClass(), (object)['👍' => 2, '🎉' => 1]], array_column($items, 'reactions'));
		$this->assertSame([[], ['👍']], array_column($items, 'myReactions'));
		$this->assertSame('{"👍":2,"🎉":1}', json_encode($items[1]['reactions'], JSON_UNESCAPED_UNICODE));
		$this->assertSame('{}', json_encode($items[0]['reactions']));
	}

	public function testAddReaction(): void {
		$room = $this->room();
		$this->reacting($room);
		$this->chat->method('getComment')->with($room, '7')->willReturnOnConsecutiveCalls(
			$this->comment(7, 'Ship it', 'bob'),
			$this->comment(7, 'Ship it', 'bob', reactions: ['👍' => 1]),
		);
		$this->reactions->expects($this->once())->method('addReactionMessage')
			->with($room, Attendee::ACTOR_USERS, 'alice', 'Alice', 7, '👍');
		$this->reactions->method('getReactionsByActorForMessages')->willReturn([7 => ['👍']]);

		$result = $this->call('add_reaction', ['token' => 'abc', 'messageId' => 7, 'reaction' => '👍'])['structuredContent'];
		$this->assertSame(7, $result['id']);
		$this->assertEquals((object)['👍' => 1], $result['reactions']);
		$this->assertSame(['👍'], $result['myReactions']);
	}

	public function testAddingAReactionTwiceChangesNothing(): void {
		$this->reacting();
		$this->chat->method('getComment')->willReturn($this->comment(7, 'Ship it', 'bob', reactions: ['👍' => 1]));
		$this->reactions->method('addReactionMessage')->willThrowException(new ReactionAlreadyExistsException());
		$this->reactions->method('getReactionsByActorForMessages')->willReturn([7 => ['👍']]);

		$result = $this->call('add_reaction', ['token' => 'abc', 'messageId' => 7, 'reaction' => '👍']);
		$this->assertFalse($result['isError'] ?? false);
		$this->assertEquals((object)['👍' => 1], $result['structuredContent']['reactions']);
	}

	public function testRemoveReaction(): void {
		$room = $this->room();
		$this->reacting($room);
		$this->chat->method('getComment')->willReturn($this->comment(7, 'Ship it', 'bob'));
		$this->reactions->expects($this->once())->method('deleteReactionMessage')
			->with($room, Attendee::ACTOR_USERS, 'alice', 'Alice', 7, '👍');

		$result = $this->call('remove_reaction', ['token' => 'abc', 'messageId' => 7, 'reaction' => '👍'])['structuredContent'];
		$this->assertSame([], $result['myReactions']);
		$this->assertEquals(new \stdClass(), $result['reactions']);
	}

	public function testRemovingAReactionNotGiven(): void {
		$this->reacting();
		$this->chat->method('getComment')->willReturn($this->comment(7, 'Ship it', 'bob'));
		$this->reactions->method('deleteReactionMessage')->willThrowException(new NotFoundException());
		$this->assertRefused('Not found: reaction 🎉 on message 7', 'remove_reaction', ['token' => 'abc', 'messageId' => 7, 'reaction' => '🎉']);
	}

	/**
	 * @return array<string, array{string, \Closure(self): void}>
	 */
	public static function refusedReactions(): array {
		return [
			'read-only' => ['Read-only: conversation abc', static function (self $t): void {
				$t->reacting($t->room(readOnly: Room::READ_ONLY));
			}],
			'changelog' => ['Read-only: conversation abc', static function (self $t): void {
				$t->reacting($t->room(type: Room::TYPE_CHANGELOG));
			}],
			'lobby' => ['Not permitted: conversation abc', static function (self $t): void {
				$t->reacting($t->room(lobby: Webinary::LOBBY_NON_MODERATORS));
			}],
			'no react permission' => ['Not permitted: conversation abc', static function (self $t): void {
				$t->reacting(permissions: Attendee::PERMISSIONS_CHAT);
			}],
			'unknown message' => ['Not found: message 7', static function (self $t): void {
				$t->reacting();
				$t->chat->method('getComment')->willThrowException(new NotFoundException());
			}],
			'system message' => ['Not a chat message: 7', static function (self $t): void {
				$t->reacting();
				$t->chat->method('getComment')->willReturn($t->comment(7, 'Bob joined', 'bob', verb: 'system'));
			}],
			'deleted message' => ['Not a chat message: 7', static function (self $t): void {
				$t->reacting();
				$t->chat->method('getComment')->willReturn($t->comment(7, 'gone', verb: ChatManager::VERB_MESSAGE_DELETED));
			}],
			'not an emoji' => ['Not a single emoji: ok', static function (self $t): void {
				$t->reacting();
				$t->chat->method('getComment')->willReturn($t->comment(7, 'Ship it', 'bob'));
			}],
		];
	}

	/** @param \Closure(self): void $given */
	#[DataProvider('refusedReactions')]
	public function testReactionsFollowTalksRules(string $error, \Closure $given): void {
		$given($this);
		$this->reactions->expects($this->never())->method('addReactionMessage');
		$this->reactions->expects($this->never())->method('deleteReactionMessage');
		$reaction = $error === 'Not a single emoji: ok' ? 'ok' : '👍';
		foreach (['add_reaction', 'remove_reaction'] as $tool) {
			$this->assertRefused($error, $tool, ['token' => 'abc', 'messageId' => 7, 'reaction' => $reaction]);
		}
	}

	public function testReactionsNotSupportedByTheDatabase(): void {
		$this->reacting();
		$this->chat->method('getComment')->willReturn($this->comment(7, 'Ship it', 'bob'));
		$this->reactions->method('addReactionMessage')->willThrowException(new ReactionNotSupportedException());
		$this->assertRefused('Not supported: reactions', 'add_reaction', ['token' => 'abc', 'messageId' => 7, 'reaction' => '👍']);
	}

	public function testReactionIsAtMost32Characters(): void {
		$validator = new SchemaValidator();
		foreach ($this->provider->getTools($this->context) as $tool) {
			if (str_ends_with($tool->name, '_reaction')) {
				$this->assertSame('reaction must be at most 32 characters long', $validator->validate($tool->inputSchema, ['token' => 'abc', 'messageId' => 7, 'reaction' => str_repeat('a', 33)]), $tool->name);
			}
		}
	}
}
