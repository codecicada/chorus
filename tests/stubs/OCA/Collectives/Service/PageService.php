<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Collectives\Service;

use OCA\Collectives\Model\PageInfo;
use OCP\Files\File;

/**
 * Stub of the Collectives app (4.8.0), for unit tests only: the provider mocks it. Only what
 * Chorus uses, with the app's signatures.
 */
class PageService {
	/**
	 * @throws NotFoundException
	 * @throws NotPermittedException
	 * @throws MissingDependencyException
	 */
	public function verifyEditPermissions(int $collectiveId, string $userId): void {
	}

	/**
	 * @throws NotFoundException
	 */
	public function getPageFile(int $collectiveId, int $fileId, string $userId): File {
		throw new NotFoundException('stub');
	}

	/**
	 * @return PageInfo[]
	 */
	public function findAll(int $collectiveId, string $userId): array {
		return [];
	}

	/**
	 * @return PageInfo[]
	 */
	public function findByString(int $collectiveId, string $search, string $userId): array {
		return [];
	}

	public function find(int $collectiveId, int $id, string $userId): PageInfo {
		return new PageInfo();
	}

	public function create(int $collectiveId, int $parentId, string $title, ?int $templateId, string $userId, ?string $defaultTitle = null): PageInfo {
		return new PageInfo();
	}

	public function touch(int $collectiveId, int $id, string $userId): PageInfo {
		return new PageInfo();
	}
}
