<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Contacts;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCP\Constants;
use OCP\Contacts\IManager;
use OCP\IAddressBook;

/**
 * Contacts in the user's address books, through the public OCP\Contacts API.
 *
 * IAddressBook writes straight to the backend without checking the address book's permissions,
 * so this provider checks getPermissions() before each write: create to create, update to update
 * or delete. The system address book (every
 * user of the instance) is skipped.
 */
class ContactsToolProvider implements IToolProvider {
	public const DEFAULT_LIMIT = 50;
	public const MAX_LIMIT = 200;
	private const SEARCH_PROPERTIES = ['FN', 'EMAIL', 'TEL', 'ORG', 'NICKNAME'];

	public function __construct(
		private IManager $contactsManager,
		private CardLookup $lookup,
	) {
	}

	public function getTools(ToolContext $context): array {
		$addressBook = ['type' => 'string', 'minLength' => 1, 'description' => 'Address book id from contacts_list_address_books, for example "contacts".'];
		$id = ['type' => 'string', 'minLength' => 1, 'description' => 'Contact id from contacts_search.'];
		$list = static fn (string $what): array => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => $what];
		$text = static fn (string $what): array => ['type' => 'string', 'description' => $what];
		$fields = [
			'name' => ['type' => 'string', 'minLength' => 1, 'description' => 'Full name, for example "Ada Lovelace".'],
			'emails' => $list('Email addresses. Replaces all of them; an empty list removes them.'),
			'phones' => $list('Phone numbers. Replaces all of them; an empty list removes them.'),
			'organization' => $text('Organization.'),
			'title' => $text('Job title.'),
			'note' => $text('Note.'),
			'birthday' => $text('Birthday as an ISO 8601 date, for example "1815-12-10".'),
		];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];

		return [
			new ToolDefinition(
				'list_address_books', 'List address books',
				'List the user\'s address books, including address books shared with them, and whether each one is writable.',
				$object([], []), readOnly: true,
				untrusted: ['items[].name'],
			),
			new ToolDefinition(
				'search', 'Search contacts',
				'Find contacts by name, email, phone or organization, sorted by name. Without a query, list contacts.',
				$object([
					'query' => $text('Text to look for.'),
					'addressBook' => $addressBook,
					'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'description' => 'At most this many contacts. Default 50.'],
				], []),
				readOnly: true,
				untrusted: ['items[].name', 'items[].emails[]', 'items[].phones[]', 'items[].organization', 'items[].title', 'items[].note'],
				loggedArguments: ['addressBook'],
			),
			new ToolDefinition(
				'create_contact', 'Create a contact', 'Create a contact.',
				$object(['addressBook' => $addressBook] + $fields, ['addressBook', 'name']),
				destructive: false,
				openWorld: false,
				loggedArguments: ['addressBook'],
			),
			new ToolDefinition(
				'update_contact', 'Update a contact',
				'Change the given fields of a contact and keep the rest. An empty value removes a field.',
				$object(['addressBook' => $addressBook, 'id' => $id] + $fields, ['addressBook', 'id']),
				destructive: true, idempotent: true,
				openWorld: false,
				untrusted: ['name', 'emails[]', 'phones[]', 'organization', 'title', 'note'],
				loggedArguments: ['addressBook', 'id'],
			),
			new ToolDefinition(
				'delete_contact', 'Delete a contact',
				'Delete a contact. This is permanent: contacts have no trash bin.',
				$object(['addressBook' => $addressBook, 'id' => $id], ['addressBook', 'id']),
				destructive: true,
				openWorld: false,
				loggedArguments: ['addressBook', 'id'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		return match ($name) {
			'list_address_books' => $this->listAddressBooks($userId),
			'search' => $this->search($userId, $arguments),
			'create_contact' => $this->create($userId, $arguments),
			'update_contact' => $this->update($userId, $arguments),
			'delete_contact' => $this->delete($userId, $arguments),
			default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
		};
	}

	private function listAddressBooks(string $userId): ToolResult {
		return ToolResult::list(array_map(static fn (IAddressBook $book): array => [
			'id' => $book->getUri(),
			'name' => $book->getDisplayName() ?? $book->getUri(),
			'writable' => self::allows($book, Constants::PERMISSION_CREATE),
			'shared' => $book->isShared(),
		], $this->addressBooks($userId)));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function search(string $userId, array $arguments): ToolResult {
		$query = self::optionalString($arguments, 'query') ?? '';
		$limit = $arguments['limit'] ?? self::DEFAULT_LIMIT;
		if (!is_int($limit) || $limit < 1 || $limit > self::MAX_LIMIT) {
			throw new InvalidToolArgumentException('limit must be an integer from 1 to ' . self::MAX_LIMIT);
		}
		$uri = self::optionalString($arguments, 'addressBook');
		$books = $uri === null ? $this->addressBooks($userId) : [$this->addressBook($userId, $uri)];

		$contacts = [];
		foreach ($books as $book) {
			foreach ($book->search($query, self::SEARCH_PROPERTIES, ['limit' => $limit]) as $card) {
				if (is_array($card)) {
					$contacts[] = ContactFields::fromCard($card, $book->getUri());
				}
			}
		}
		usort($contacts, static fn (array $a, array $b): int => [mb_strtolower((string)$a['name']), $a['id']] <=> [mb_strtolower((string)$b['name']), $b['id']]);
		return ToolResult::list(array_slice($contacts, 0, $limit));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function create(string $userId, array $arguments): ToolResult {
		$book = $this->addressBook($userId, self::requiredString($arguments, 'addressBook'));
		self::requiredString($arguments, 'name');
		if (!self::allows($book, Constants::PERMISSION_CREATE)) {
			throw new InvalidToolArgumentException('Address book is read-only: ' . $book->getUri());
		}
		$card = $book->createOrUpdate(ContactFields::toProperties($arguments));
		return ToolResult::data(ContactFields::fromCard(is_array($card) ? $card : [], $book->getUri()));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function update(string $userId, array $arguments): ToolResult {
		$book = $this->addressBook($userId, self::requiredString($arguments, 'addressBook'));
		$id = self::requiredString($arguments, 'id');
		$properties = ContactFields::toProperties($arguments);
		if ($properties === []) {
			throw new InvalidToolArgumentException('Give at least one field to change');
		}
		if (isset($properties['FN']) && $properties['FN'] === []) {
			throw new InvalidToolArgumentException('name must not be empty');
		}
		if (!self::allows($book, Constants::PERMISSION_UPDATE)) {
			throw new InvalidToolArgumentException('Address book is read-only: ' . $book->getUri());
		}
		$this->cardId($book, $id);
		$card = $book->createOrUpdate(['URI' => $id] + $properties);
		return ToolResult::data(ContactFields::fromCard(is_array($card) ? $card : [], $book->getUri()));
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function delete(string $userId, array $arguments): ToolResult {
		$book = $this->addressBook($userId, self::requiredString($arguments, 'addressBook'));
		$id = self::requiredString($arguments, 'id');
		// Nextcloud maps CardDAV's {DAV:}write, which includes removing a card, to create and update
		// only, and reports no delete permission even to the owner. So delete needs update.
		if (!self::allows($book, Constants::PERMISSION_UPDATE)) {
			throw new InvalidToolArgumentException('Address book is read-only: ' . $book->getUri());
		}
		if (!$book->delete($this->cardId($book, $id))) {
			return ToolResult::error('Could not delete the contact ' . $id);
		}
		return ToolResult::data(['deleted' => $id]);
	}

	private function cardId(IAddressBook $book, string $id): int {
		return $this->lookup->find((int)$book->getKey(), $id) ?? throw new InvalidToolArgumentException('Not found: contact ' . $id);
	}

	/**
	 * @return list<IAddressBook> the user's address books, without the system address book
	 */
	private function addressBooks(string $userId, ?string $uri = null): array {
		// getAddressBooksForPrincipal() returns nothing for an empty list of URIs, so all address
		// books come from getUserAddressBooks(): those of the signed-in user, who is the caller of
		// every Chorus request.
		$books = $uri === null
			? array_values($this->contactsManager->getUserAddressBooks())
			: $this->contactsManager->getAddressBooksForPrincipal('principals/users/' . $userId, [$uri]);
		return array_values(array_filter(
			$books,
			static fn (IAddressBook $book): bool => !$book->isSystemAddressBook() && ($uri === null || $book->getUri() === $uri),
		));
	}

	private function addressBook(string $userId, string $uri): IAddressBook {
		return $this->addressBooks($userId, $uri)[0] ?? throw new InvalidToolArgumentException('Not found: address book ' . $uri);
	}

	private static function allows(IAddressBook $book, int $permission): bool {
		return ($book->getPermissions() & $permission) === $permission;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function optionalString(array $arguments, string $key): ?string {
		$value = $arguments[$key] ?? null;
		if ($value !== null && !is_string($value)) {
			throw new InvalidToolArgumentException($key . ' must be a string');
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function requiredString(array $arguments, string $key): string {
		$value = self::optionalString($arguments, $key);
		if ($value === null || $value === '') {
			throw new InvalidToolArgumentException('Missing required argument: ' . $key);
		}
		return $value;
	}
}
