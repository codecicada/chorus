<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Db;

/**
 * Stub of the News app (29.0.0), for unit tests only: the provider mocks it. Only what Chorus
 * uses, with the app's signatures.
 */
class ListType {
	public const FEED = 0;
	public const FOLDER = 1;
	public const STARRED = 2;
	public const ALL_ITEMS = 3;
	public const SHARED = 4;
	public const EXPLORE = 5;
	public const UNREAD = 6;
}
