<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Notes\Service;

/**
 * Stub of the Notes app (6.1.1), for unit tests only: the provider mocks it. Only the methods
 * Chorus calls, with the app's signatures.
 */
class NotesService {
	/**
	 * @return array{notes: array<int, Note>, categories: list<string>, folders: list<mixed>}
	 */
	public function getAll(string $userId, bool $autoCreateNotesFolder = false): array {
		return ['notes' => [], 'categories' => [], 'folders' => []];
	}

	/**
	 * @throws NoteDoesNotExistException
	 */
	public function get(string $userId, int $id): Note {
		throw new NoteDoesNotExistException();
	}

	/**
	 * @return list<Note>
	 */
	public function search(string $userId, string $search): array {
		return [];
	}

	public function create(string $userId, string $title, string $category): Note {
		return new Note();
	}

	/**
	 * @throws NoteDoesNotExistException
	 */
	public function delete(string $userId, int $id): void {
	}

	public function getTitleFromContent(string $content): string {
		return '';
	}
}
