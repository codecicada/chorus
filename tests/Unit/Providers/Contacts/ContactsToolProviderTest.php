<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Contacts;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\Contacts\CardLookup;
use OCA\Chorus\Providers\Contacts\ContactsToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCP\Constants;
use OCP\Contacts\IManager;
use OCP\IAddressBook;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ContactsToolProviderTest extends TestCase {
	private IManager&MockObject $manager;
	private CardLookup&MockObject $lookup;
	private ContactsToolProvider $provider;
	private ToolContext $context;
	/** @var array<string, IAddressBook&MockObject> */
	private array $books = [];

	protected function setUp(): void {
		$this->manager = $this->createMock(IManager::class);
		$this->lookup = $this->createMock(CardLookup::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$this->provider = new ContactsToolProvider($this->manager, $this->lookup);

		$this->addBook('contacts', '1', Constants::PERMISSION_ALL, shared: false);
		$this->addBook('team', '2', Constants::PERMISSION_READ, shared: true);
		$this->addBook('shared-rw', '3', Constants::PERMISSION_READ | Constants::PERMISSION_CREATE | Constants::PERMISSION_UPDATE, shared: true);
		$this->addBook('z-server-generated--system', '4', Constants::PERMISSION_READ, shared: false, system: true);
		// As in Nextcloud: an empty list of URIs gives no address book.
		$this->manager->method('getAddressBooksForPrincipal')->willReturnCallback(function (string $principal, array $uris): array {
			$this->assertSame('principals/users/alice', $principal);
			return array_values(array_filter($this->books, static fn ($b): bool => in_array($b->getUri(), $uris, true)));
		});
		$this->manager->method('getUserAddressBooks')->willReturnCallback(fn (): array => $this->books);
	}

	private function addBook(string $uri, string $key, int $permissions, bool $shared, bool $system = false): void {
		$book = $this->createMock(IAddressBook::class);
		$book->method('getUri')->willReturn($uri);
		$book->method('getKey')->willReturn($key);
		$book->method('getDisplayName')->willReturn(ucfirst($uri));
		$book->method('getPermissions')->willReturn($permissions);
		$book->method('isShared')->willReturn($shared);
		$book->method('isSystemAddressBook')->willReturn($system);
		$this->books[$uri] = $book;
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

	private const ADA = [
		'URI' => 'ada.vcf', 'UID' => 'ada', 'FN' => 'Ada Lovelace',
		'EMAIL' => ['ada@example.com', 'ada@work.example'], 'ORG' => 'Analytical', 'BDAY' => '18151210',
	];

	public function testEverySchemaIsOneChorusCanEnforce(): void {
		$validator = new SchemaValidator();
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertNull($validator->check($tool->inputSchema), $tool->name);
		}
	}

	public function testPublishesFiveToolsWithHonestHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive];
		}
		$this->assertSame([
			'list_address_books' => [true, false],
			'search' => [true, false],
			'create_contact' => [false, false],
			'update_contact' => [false, true],
			'delete_contact' => [false, true],
		], $hints);
	}

	public function testAWriteGrantAllowsSearchingAndCreatingOnly(): void {
		$allowed = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if (Level::Write->allows(Level::forTool($tool))) {
				$allowed[] = $tool->name;
			}
		}
		$this->assertSame(['list_address_books', 'search', 'create_contact'], $allowed);
	}

	public function testListAddressBooksSkipsTheSystemBook(): void {
		$this->assertSame(['items' => [
			['id' => 'contacts', 'name' => 'Contacts', 'writable' => true, 'shared' => false],
			['id' => 'team', 'name' => 'Team', 'writable' => false, 'shared' => true],
			['id' => 'shared-rw', 'name' => 'Shared-rw', 'writable' => true, 'shared' => true],
		]], $this->call('list_address_books')['structuredContent']);
	}

	public function testUnknownAndSystemAddressBooks(): void {
		$this->assertRefused('Not found: address book nope', 'search', ['addressBook' => 'nope']);
		$this->assertRefused('Not found: address book z-server-generated--system', 'search', ['addressBook' => 'z-server-generated--system']);
	}

	public function testSearchMapsAndSortsContacts(): void {
		$this->books['contacts']->expects($this->once())->method('search')
			->with('ada', ['FN', 'EMAIL', 'TEL', 'ORG', 'NICKNAME'], ['limit' => 50])
			->willReturn([['URI' => 'zed.vcf', 'FN' => 'Zed'], self::ADA]);
		$this->books['team']->method('search')->willReturn([]);
		$this->books['shared-rw']->method('search')->willReturn([]);
		$this->books['z-server-generated--system']->expects($this->never())->method('search');
		$items = $this->call('search', ['query' => 'ada'])['structuredContent']['items'];
		$this->assertSame(['Ada Lovelace', 'Zed'], array_column($items, 'name'));
		$this->assertSame([
			'addressBook' => 'contacts', 'id' => 'ada.vcf', 'name' => 'Ada Lovelace',
			'emails' => ['ada@example.com', 'ada@work.example'], 'phones' => [],
			'organization' => 'Analytical', 'title' => null, 'note' => null, 'birthday' => '1815-12-10',
		], $items[0]);
	}

	public function testSearchInOneAddressBookWithALimit(): void {
		$this->books['team']->expects($this->never())->method('search');
		$this->books['contacts']->expects($this->once())->method('search')->with('', $this->anything(), ['limit' => 2])
			->willReturn([['URI' => 'a.vcf', 'FN' => 'A'], ['URI' => 'b.vcf', 'FN' => 'B']]);
		$this->assertCount(2, $this->call('search', ['addressBook' => 'contacts', 'limit' => 2])['structuredContent']['items']);
	}

	public function testCreateContact(): void {
		$this->books['contacts']->expects($this->once())->method('createOrUpdate')
			->with(['FN' => 'Ada Lovelace', 'N' => 'Lovelace;Ada;;;', 'EMAIL' => ['ada@example.com'], 'BDAY' => '1815-12-10'])
			->willReturn(['URI' => 'new.vcf', 'FN' => 'Ada Lovelace', 'EMAIL' => ['ada@example.com'], 'BDAY' => '1815-12-10']);
		$result = $this->call('create_contact', ['addressBook' => 'contacts', 'name' => 'Ada Lovelace', 'emails' => ['ada@example.com'], 'birthday' => '1815-12-10'])['structuredContent'];
		$this->assertSame(['new.vcf', ['ada@example.com'], '1815-12-10'], [$result['id'], $result['emails'], $result['birthday']]);
	}

	public function testCreateRefusals(): void {
		$this->books['team']->expects($this->never())->method('createOrUpdate');
		$this->books['contacts']->expects($this->never())->method('createOrUpdate');
		$this->assertRefused('Address book is read-only: team', 'create_contact', ['addressBook' => 'team', 'name' => 'X']);
		$this->assertRefused('birthday must be an ISO 8601 date', 'create_contact', ['addressBook' => 'contacts', 'name' => 'X', 'birthday' => 'next May']);
		$this->assertRefused('birthday must be an ISO 8601 date', 'create_contact', ['addressBook' => 'contacts', 'name' => 'X', 'birthday' => '2026-02-30']);
		$this->assertRefused('Missing required argument: name', 'create_contact', ['addressBook' => 'contacts', 'name' => '']);
	}

	public function testUpdateChangesOnlyTheGivenFields(): void {
		$this->lookup->method('find')->with(1, 'ada.vcf')->willReturn(7);
		$this->books['contacts']->expects($this->once())->method('createOrUpdate')
			->with(['URI' => 'ada.vcf', 'TEL' => ['+1 555 0100'], 'NOTE' => []])
			->willReturn(self::ADA + ['TEL' => ['+1 555 0100']]);
		$result = $this->call('update_contact', ['addressBook' => 'contacts', 'id' => 'ada.vcf', 'phones' => ['+1 555 0100'], 'note' => ''])['structuredContent'];
		$this->assertSame(['+1 555 0100'], $result['phones']);
		$this->assertSame('Analytical', $result['organization']);
	}

	public function testUpdateRefusals(): void {
		$this->lookup->method('find')->willReturnMap([[1, 'ada.vcf', 7], [1, 'gone.vcf', null], [2, 'ada.vcf', 9]]);
		$this->books['contacts']->expects($this->never())->method('createOrUpdate');
		$this->assertRefused('Give at least one field to change', 'update_contact', ['addressBook' => 'contacts', 'id' => 'ada.vcf']);
		$this->assertRefused('Not found: contact gone.vcf', 'update_contact', ['addressBook' => 'contacts', 'id' => 'gone.vcf', 'title' => 'x']);
		$this->assertRefused('Address book is read-only: team', 'update_contact', ['addressBook' => 'team', 'id' => 'ada.vcf', 'title' => 'x']);
	}

	public function testDeleteContact(): void {
		$this->lookup->method('find')->with(1, 'ada.vcf')->willReturn(7);
		$this->books['contacts']->expects($this->once())->method('delete')->with(7)->willReturn(true);
		$this->assertSame(['deleted' => 'ada.vcf'], $this->call('delete_contact', ['addressBook' => 'contacts', 'id' => 'ada.vcf'])['structuredContent']);
	}

	public function testDeleteRefusals(): void {
		$this->lookup->method('find')->willReturnMap([[1, 'gone.vcf', null], [2, 'ada.vcf', 9]]);
		$this->books['contacts']->expects($this->never())->method('delete');
		$this->books['team']->expects($this->never())->method('delete');
		$this->assertRefused('Not found: contact gone.vcf', 'delete_contact', ['addressBook' => 'contacts', 'id' => 'gone.vcf']);
		$this->assertRefused('Address book is read-only: team', 'delete_contact', ['addressBook' => 'team', 'id' => 'ada.vcf']);
	}

	public function testDeleteNeedsUpdateNotDeletePermission(): void {
		// The owner's own address book reports create and update, never delete.
		$this->addBook('own', '5', Constants::PERMISSION_READ | Constants::PERMISSION_CREATE | Constants::PERMISSION_UPDATE, shared: false);
		$this->lookup->method('find')->with(5, 'ada.vcf')->willReturn(7);
		$this->books['own']->expects($this->once())->method('delete')->with(7)->willReturn(true);
		$this->assertSame(['deleted' => 'ada.vcf'], $this->call('delete_contact', ['addressBook' => 'own', 'id' => 'ada.vcf'])['structuredContent']);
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
			'list_address_books' => [false, ['items[].name']],
			'search' => [false, ['items[].name', 'items[].emails[]', 'items[].phones[]', 'items[].organization', 'items[].title', 'items[].note']],
			'update_contact' => [false, ['name', 'emails[]', 'phones[]', 'organization', 'title', 'note']],
		], $marks);
	}
}
