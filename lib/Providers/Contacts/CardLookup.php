<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Contacts;

use OCA\DAV\CardDAV\CardDavBackend;
use OCP\Server;

/**
 * Finds a card by its file name, for update and delete.
 *
 * OCP\IAddressBook::delete() takes the card's database id, which no public API returns, and
 * createOrUpdate() with an unknown URI fails inside the backend. So this asks
 * OCA\DAV\CardDAV\CardDavBackend::getCard() (internal to the dav app). The write itself stays on
 * the public IAddressBook.
 *
 * No other file of this provider touches OCA\DAV, so unit tests mock this class.
 */
class CardLookup {
	/**
	 * @return int|null the card's id, or null when the address book has no such card
	 */
	public function find(int $addressBookId, string $uri): ?int {
		$card = Server::get(CardDavBackend::class)->getCard($addressBookId, $uri);
		return is_array($card) && isset($card['id']) ? (int)$card['id'] : null;
	}
}
