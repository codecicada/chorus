<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Search;

use OCP\Files\Search\ISearchOperator;
use OCP\Files\Search\ISearchQuery;
use OCP\IUser;

/**
 * A file search for one user, newest first, with a limit, on the public
 * OCP\Files\Search\ISearchQuery: core's own SearchQuery is private.
 */
final class Query implements ISearchQuery {
	public function __construct(
		private ISearchOperator $operation,
		private int $limit,
		private IUser $user,
	) {
	}

	public function getSearchOperation() {
		return $this->operation;
	}

	public function getLimit() {
		return $this->limit;
	}

	public function getOffset() {
		return 0;
	}

	public function getOrder() {
		return [new Order()];
	}

	public function getUser() {
		return $this->user;
	}

	public function limitToHome(): bool {
		return false;
	}

	public function getSelectFields(): array {
		return [];
	}
}
