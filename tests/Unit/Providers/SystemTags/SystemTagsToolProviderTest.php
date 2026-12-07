<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\SystemTags;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\SystemTags\SystemTagsToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IUser;
use OCP\IUserManager;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SystemTagsToolProviderTest extends TestCase {
	private ISystemTagManager&MockObject $tags;
	private ISystemTagObjectMapper&MockObject $mapper;
	private Folder&MockObject $home;
	private IUser&MockObject $user;
	private SystemTagsToolProvider $provider;
	private ToolContext $context;
	/** @var array<string, ISystemTag&MockObject> */
	private array $all = [];
	/** @var array<string, list<string>> tag ids by file id */
	private array $assigned = [];
	/** @var list<string> */
	private array $calls = [];

	protected function setUp(): void {
		$this->tags = $this->createMock(ISystemTagManager::class);
		$this->tags->method('getAllTags')->willReturnCallback(fn (): array => $this->all);
		$this->tags->method('canUserSeeTag')->willReturnCallback(static fn (ISystemTag $tag): bool => $tag->getName() !== 'Hidden');
		$this->tags->method('canUserAssignTag')->willReturnCallback(static fn (ISystemTag $tag): bool => $tag->getName() !== 'Locked');
		$this->mapper = $this->createMock(ISystemTagObjectMapper::class);
		$this->mapper->method('getTagIdsForObjects')->willReturnCallback(fn (array $ids, string $type): array => [$ids[0] => $this->assigned[$ids[0]] ?? []]);
		$this->mapper->method('assignTags')->willReturnCallback(function (string $id, string $type, $tagIds): void {
			$this->calls[] = "assign $id $type " . implode(',', (array)$tagIds);
			$this->assigned[$id] = array_values(array_unique(array_merge($this->assigned[$id] ?? [], (array)$tagIds)));
		});
		$this->mapper->method('unassignTags')->willReturnCallback(function (string $id, string $type, $tagIds): void {
			$this->calls[] = "unassign $id $type " . implode(',', (array)$tagIds);
			$this->assigned[$id] = array_values(array_diff($this->assigned[$id] ?? [], (array)$tagIds));
		});
		$this->home = $this->createMock(Folder::class);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($this->home);
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('alice')->willReturn($this->user);
		$this->context = new ToolContext($this->user);
		foreach (['1' => 'Invoice', '2' => 'Hidden', '3' => 'Locked', '4' => 'Archive'] as $id => $name) {
			$this->tag((string)$id, $name);
		}
		$this->provider = new SystemTagsToolProvider($this->tags, $this->mapper, $root, $users);
	}

	private function tag(string $id, string $name): ISystemTag&MockObject {
		$tag = $this->createMock(ISystemTag::class);
		$tag->method('getId')->willReturn($id);
		$tag->method('getName')->willReturn($name);
		return $this->all[$id] = $tag;
	}

	private function file(string $path, int $id, int $permissions = Constants::PERMISSION_ALL): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getPermissions')->willReturn($permissions);
		$this->home->method('get')->willReturnCallback(fn (string $p): Node => $p === $path ? $file : throw new NotFoundException($p));
		return $file;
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

	public function testPublishesThreeToolsWithHonestHints(): void {
		$hints = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive, $tool->idempotent];
			$this->assertTrue(Level::Write->allows(Level::forTool($tool)), $tool->name);
		}
		$this->assertSame([
			'list_tags' => [true, false, false],
			'tag' => [false, false, false],
			'untag' => [false, false, true],
		], $hints);
	}

	public function testListTheVisibleTagsByName(): void {
		$this->assertSame(['items' => [
			['id' => '4', 'name' => 'Archive', 'assignable' => true],
			['id' => '1', 'name' => 'Invoice', 'assignable' => true],
			['id' => '3', 'name' => 'Locked', 'assignable' => false],
		]], $this->call('list_tags')['structuredContent']);
	}

	public function testListTheTagsOfAFile(): void {
		$this->file('bill.pdf', 42);
		$this->assigned['42'] = ['1', '2'];
		$this->assertSame(['Invoice'], array_column($this->call('list_tags', ['path' => '/bill.pdf'])['structuredContent']['items'], 'name'));
		$this->assertRefused('Not found: /nope.pdf', 'list_tags', ['path' => 'nope.pdf']);
	}

	public function testTagAndUntagAFile(): void {
		$this->file('bill.pdf', 42);
		$result = $this->call('tag', ['path' => 'bill.pdf', 'tag' => 'Invoice'])['structuredContent'];
		$this->assertSame(['path' => 'bill.pdf', 'tags' => ['Invoice']], $result);
		$this->assertSame(['path' => 'bill.pdf', 'tags' => []], $this->call('untag', ['path' => 'bill.pdf', 'tag' => 'Invoice'])['structuredContent']);
		$this->call('untag', ['path' => 'bill.pdf', 'tag' => 'Invoice']);
		$this->assertSame(['assign 42 files 1', 'unassign 42 files 1', 'unassign 42 files 1'], $this->calls);
	}

	public function testTagRefusals(): void {
		$this->file('bill.pdf', 42);
		$this->assertRefused('Not found: tag NoSuchTag', 'tag', ['path' => 'bill.pdf', 'tag' => 'NoSuchTag']);
		$this->assertRefused('Not found: tag Hidden', 'tag', ['path' => 'bill.pdf', 'tag' => 'Hidden']);
		$this->assertRefused('Not permitted: tag Locked', 'tag', ['path' => 'bill.pdf', 'tag' => 'Locked']);
		$this->assertRefused('Not permitted: tag Locked', 'untag', ['path' => 'bill.pdf', 'tag' => 'Locked']);
		$this->assertSame([], $this->calls);
	}

	public function testAFileTheUserMayNotChange(): void {
		$this->file('shared.pdf', 43, Constants::PERMISSION_READ | Constants::PERMISSION_SHARE);
		$this->assertRefused('Not permitted: /shared.pdf', 'tag', ['path' => 'shared.pdf', 'tag' => 'Invoice']);
		$this->assertRefused('Not permitted: /shared.pdf', 'untag', ['path' => 'shared.pdf', 'tag' => 'Invoice']);
		$this->assertSame([], $this->calls);
	}

	public function testCreateAMissingTagWhenAllowed(): void {
		$this->file('bill.pdf', 42);
		$this->tags->method('canUserCreateTag')->with($this->user)->willReturnOnConsecutiveCalls(true, false);
		$this->tags->expects($this->once())->method('createTag')->with('Paid', true, true, $this->user)->willReturnCallback(fn (): ISystemTag => $this->tag('5', 'Paid'));
		$this->assertSame(['Paid'], $this->call('tag', ['path' => 'bill.pdf', 'tag' => 'Paid', 'create' => true])['structuredContent']['tags']);
		$this->assertRefused('Not permitted: create tag Unpaid', 'tag', ['path' => 'bill.pdf', 'tag' => 'Unpaid', 'create' => true]);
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
			'list_tags' => [false, ['items[].name']],
			'tag' => [false, ['tags[]']],
			'untag' => [false, ['tags[]']],
		], $marks);
	}
}
