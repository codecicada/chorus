<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk\Chat;

use OCA\Talk\Participant;
use OCA\Talk\Room;
use OCP\Comments\IComment;

/**
 * Stub of the Talk app (24.0.8), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class ChatManager {
	public const MAX_CHAT_LENGTH = 32000;
	public const VERB_MESSAGE = 'comment';
	public const VERB_OBJECT_SHARED = 'object_shared';
	public const VERB_MESSAGE_DELETED = 'comment_deleted';
	public const UNREAD_FIRST_MESSAGE = -2;

	public function sendMessage(
		Room $chat,
		?Participant $participant,
		string $actorType,
		string $actorId,
		string $message,
		\DateTime $creationDateTime,
		?IComment $replyTo = null,
		string $referenceId = '',
		bool $silent = false,
		bool $rateLimitGuestMentions = true,
		int $threadId = 0,
		string $threadTitle = '',
		bool $fromScheduledMessage = false,
		string $verb = self::VERB_MESSAGE,
		array $extraMetaData = [],
	): IComment {
		throw new \LogicException('stub');
	}

	public function deleteMessage(Room $chat, IComment $comment, Participant $participant, \DateTime $deletionTime): IComment {
		throw new \LogicException('stub');
	}

	public function editMessage(Room $chat, IComment $comment, Participant $participant, \DateTime $editTime, string $message): IComment {
		throw new \LogicException('stub');
	}

	/**
	 * @throws \OCP\Comments\NotFoundException
	 */
	public function getComment(Room $chat, string $messageId): IComment {
		throw new \LogicException('stub');
	}

	public function getUnreadCount(Room $chat, int $lastReadMessage): int {
		return 0;
	}

	/**
	 * @return IComment[]
	 */
	public function getHistory(Room $chat, int $offset, int $limit, bool $includeLastKnown, int $threadId = 0): array {
		return [];
	}
}
