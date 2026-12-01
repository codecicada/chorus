<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Deck\Service;

use OCP\AppFramework\Http\DataResponse;

/**
 * Stub of the Deck app (1.18.7), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class CommentService {
	public function list(int $cardId, int $limit = 20, int $offset = 0): DataResponse {
		return new DataResponse([]);
	}

	public function create(int $cardId, string $message, int $replyTo = 0): DataResponse {
		return new DataResponse([]);
	}

	public function update(int $cardId, int $commentId, string $message): DataResponse {
		return new DataResponse([]);
	}

	public function delete(int $cardId, int $commentId): DataResponse {
		return new DataResponse([]);
	}
}
