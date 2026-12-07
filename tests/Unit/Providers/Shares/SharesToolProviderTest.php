<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Shares;

use OCA\Chorus\Grants\Level;
use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Providers\Shares\SharesToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\Storage\ISharedStorage;
use OCP\IConfig;
use OCP\IDateTimeZone;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Lock\ILockingProvider;
use OCP\Share\Exceptions\AlreadySharedException;
use OCP\Share\Exceptions\GenericShareException;
use OCP\Share\Exceptions\ShareNotFound;
use OCP\Share\IAttributes;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SharesToolProviderTest extends TestCase {
	private IManager&MockObject $manager;
	private Folder&MockObject $home;
	private IConfig&MockObject $config;
	private SharesToolProvider $provider;
	private ToolContext $context;
	private string $userZone = 'UTC';
	/** @var array<string, Node&MockObject> nodes by path relative to alice's folder */
	private array $nodes = [];
	/** @var list<string> */
	private array $locks = [];
	/** @var array<int, list<Node>> what alice's folder finds by file id */
	private array $byId = [];

	protected function setUp(): void {
		$this->manager = $this->createMock(IManager::class);
		$this->manager->method('shareProviderExists')->willReturnCallback(static fn (int $type): bool => in_array($type, [IShare::TYPE_USER, IShare::TYPE_GROUP, IShare::TYPE_LINK], true));
		$this->home = $this->createMock(Folder::class);
		$this->home->method('get')->willReturnCallback(fn (string $path): Node => $this->nodes[$path] ?? throw new NotFoundException($path));
		$this->home->method('getById')->willReturnCallback(fn (int $id): array => $this->byId[$id] ?? []);
		$this->home->method('getRelativePath')->willReturnCallback(static fn (string $path): ?string => str_starts_with($path, '/alice/files/') ? substr($path, strlen('/alice/files')) : null);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($this->home);
		$this->config = $this->createMock(IConfig::class);
		$this->config->method('getAppValue')->willReturnCallback(static fn (string $app, string $key, string $default): string => $default);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(static fn (string $route, array $args): string => 'https://cloud.example.com/s/' . $args['token']);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturnCallback(fn ($timestamp, ?string $userId): \DateTimeZone => new \DateTimeZone($userId === 'alice' ? $this->userZone : 'UTC'));
		$this->provider = new SharesToolProvider($this->manager, $root, $this->config, $urls, $zone);
	}

	private function node(string $path, bool $folder = true): Node&MockObject {
		$node = $this->createMock($folder ? Folder::class : File::class);
		$node->method('getPath')->willReturn('/alice/files/' . $path);
		$node->method('getName')->willReturn(basename($path));
		$node->method('getId')->willReturn(crc32($path));
		$node->method('lock')->willReturnCallback(function (int $type) use ($path): void {
			$this->locks[] = 'lock:' . $path . ':' . $type;
		});
		$node->method('unlock')->willReturnCallback(function (int $type) use ($path): void {
			$this->locks[] = 'unlock:' . $path . ':' . $type;
		});
		$this->nodes[$path] = $node;
		return $node;
	}

	private function share(int $id, int $type, string $path, ?string $with = 'bob', int $permissions = 3, string $owner = 'alice', string $by = 'alice', ?string $expiration = null, string $token = '', bool $folder = true): IShare&MockObject {
		$node = $this->nodes[$path] ?? $this->node($path, $folder);
		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn((string)$id);
		$share->method('getFullId')->willReturn('ocinternal:' . $id);
		$share->method('getShareType')->willReturn($type);
		$share->method('getNode')->willReturn($node);
		$share->method('getNodeType')->willReturn($folder ? 'folder' : 'file');
		$share->method('getTarget')->willReturn('/' . basename($path));
		$share->method('getSharedWith')->willReturn($with);
		$share->method('getSharedWithDisplayName')->willReturn($with === null ? null : ucfirst($with));
		$share->method('getPermissions')->willReturn($permissions);
		$share->method('getExpirationDate')->willReturn($expiration === null ? null : new \DateTime($expiration));
		$share->method('getNote')->willReturn('');
		$share->method('getShareOwner')->willReturn($owner);
		$share->method('getSharedBy')->willReturn($by);
		$share->method('getToken')->willReturn($token);
		$share->method('getPassword')->willReturn('secret');
		return $share;
	}

	/**
	 * A share as newShare() hands it out: its setters record into $made, which the test reads.
	 */
	private function blank(\stdClass $made): IShare&MockObject {
		$share = $this->createMock(IShare::class);
		foreach (['setNode' => 'node', 'setShareType' => 'shareType', 'setSharedWith' => 'sharedWith', 'setSharedBy' => 'sharedBy', 'setPermissions' => 'permissions', 'setExpirationDate' => 'expiration', 'setNote' => 'note', 'setHideDownload' => 'hideDownload'] as $setter => $field) {
			$share->method($setter)->willReturnCallback(function ($value) use ($made, $field, $share): IShare {
				$made->$field = $value;
				return $share;
			});
		}
		$share->method('getPermissions')->willReturnCallback(static fn () => $made->permissions ?? null);
		$share->method('getNode')->willReturnCallback(static fn () => $made->node);
		$attributes = $this->createMock(IAttributes::class);
		$attributes->method('setAttribute')->willReturnCallback(function (string $scope, string $key, mixed $value) use ($made, $attributes): IAttributes {
			$made->attributes[$scope . '.' . $key] = $value;
			return $attributes;
		});
		$share->method('newAttributes')->willReturn($attributes);
		return $share;
	}

	/**
	 * Alice's copy of `$path` lives in a share she received; that share's attributes are given.
	 *
	 * @param array<string, mixed> $parentAttributes for example ['permissions.download' => false]
	 */
	private function receivedThroughShare(string $path, array $parentAttributes, bool $parentHidesDownload = false): void {
		$node = $this->nodes[$path] ?? $this->node($path);
		$carol = $this->createMock(IUser::class);
		$carol->method('getUID')->willReturn('carol');
		$node->method('getOwner')->willReturn($carol);
		$parent = $this->createMock(IShare::class);
		$parent->method('getHideDownload')->willReturn($parentHidesDownload);
		$attributes = $this->createMock(IAttributes::class);
		$attributes->method('getAttribute')->willReturnCallback(static fn (string $scope, string $key): mixed => $parentAttributes[$scope . '.' . $key] ?? null);
		$parent->method('getAttributes')->willReturn($attributes);
		$storage = $this->createMock(ISharedStorage::class);
		$storage->method('instanceOfStorage')->willReturnCallback(static fn (string $class): bool => $class === ISharedStorage::class);
		$storage->method('getShare')->willReturn($parent);
		$node->method('getStorage')->willReturn($storage);
		$this->byId[$node->getId()] = [$node];
	}

	public function testAReshareKeepsDownloadDisabled(): void {
		$this->receivedThroughShare('Theirs', ['permissions.download' => false]);
		$made = new \stdClass();
		$this->manager->method('newShare')->willReturnCallback(fn (): IShare => $this->blank($made));
		$this->manager->expects($this->once())->method('createShare')->willReturnCallback(fn (IShare $share): IShare => $this->share(62, IShare::TYPE_USER, 'Theirs', 'dave', 1));
		$this->call('share', ['path' => 'Theirs', 'shareType' => 'user', 'shareWith' => 'dave', 'permissions' => ['read']]);
		$this->assertTrue($made->hideDownload);
		$this->assertSame(['permissions.download' => false], $made->attributes);
	}

	public function testAReshareKeepsHideDownloadButMayDownload(): void {
		$this->receivedThroughShare('Theirs', [], true);
		$made = new \stdClass();
		$this->manager->method('newShare')->willReturnCallback(fn (): IShare => $this->blank($made));
		$this->manager->method('createShare')->willReturnCallback(fn (IShare $share): IShare => $this->share(63, IShare::TYPE_USER, 'Theirs', 'dave', 1));
		$this->call('share', ['path' => 'Theirs', 'shareType' => 'user', 'shareWith' => 'dave', 'permissions' => ['read']]);
		$this->assertTrue($made->hideDownload);
		$this->assertObjectNotHasProperty('attributes', $made);
	}

	public function testTheOwnersShareAllowsDownload(): void {
		$plans = $this->node('Plans');
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$plans->method('getOwner')->willReturn($alice);
		$this->byId[$plans->getId()] = [$plans];
		$made = new \stdClass();
		$this->manager->method('newShare')->willReturnCallback(fn (): IShare => $this->blank($made));
		$this->manager->method('createShare')->willReturnCallback(fn (IShare $share): IShare => $this->share(64, IShare::TYPE_USER, 'Plans', 'bob', 1));
		$this->call('share', ['path' => 'Plans', 'shareType' => 'user', 'shareWith' => 'bob', 'permissions' => ['read']]);
		$this->assertFalse($made->hideDownload);
		$this->assertObjectNotHasProperty('attributes', $made);
	}

	public function testUpdatingAReshareKeepsDownloadDisabled(): void {
		$this->receivedThroughShare('Theirs', ['permissions.download' => false]);
		$share = $this->share(65, IShare::TYPE_USER, 'Theirs', 'dave', 1);
		$share->method('getNodeId')->willReturn(crc32('Theirs'));
		$this->manager->method('getShareById')->with('ocinternal:65')->willReturn($share);
		$attributes = $this->createMock(IAttributes::class);
		$attributes->expects($this->once())->method('setAttribute')->with('permissions', 'download', false)->willReturnSelf();
		$share->method('newAttributes')->willReturn($attributes);
		$share->expects($this->once())->method('setHideDownload')->with(true);
		$share->expects($this->once())->method('setAttributes')->with($attributes);
		$this->manager->expects($this->once())->method('updateShare')->with($share)->willReturn($share);
		$this->call('update_share', ['id' => 'ocinternal:65', 'permissions' => ['read', 'share']]);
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

	public function testPublishesFourToolsWithHonestHints(): void {
		$hints = [];
		$schemas = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			$hints[$tool->name] = [$tool->readOnly, $tool->destructive, $tool->idempotent];
			$schemas[$tool->name] = $tool->inputSchema;
		}
		$this->assertSame([
			'list_shares' => [true, false, false],
			'share' => [false, true, false],
			'update_share' => [false, true, true],
			'unshare' => [false, true, false],
		], $hints);
		$this->assertSame(['user', 'group'], $schemas['share']['properties']['shareType']['enum']);
	}

	public function testAWriteGrantOnlyLists(): void {
		$allowed = [];
		foreach ($this->provider->getTools($this->context) as $tool) {
			if (Level::Write->allows(Level::forTool($tool))) {
				$allowed[] = $tool->name;
			}
		}
		$this->assertSame(['list_shares'], $allowed);
	}

	public function testListSharesByMeOfEveryTypeWithoutPasswords(): void {
		$this->manager->method('getSharesBy')->willReturnCallback(fn (string $user, int $type): array => match ($type) {
			IShare::TYPE_USER => [$this->share(42, IShare::TYPE_USER, 'Plans', 'bob', 3, expiration: '2030-01-10')],
			IShare::TYPE_LINK => [$this->share(43, IShare::TYPE_LINK, 'Report.pdf', null, 1, token: 'AbC123', folder: false)],
			default => [],
		});
		$items = $this->call('list_shares')['structuredContent']['items'];
		$this->assertSame([
			'id' => 'ocinternal:42', 'type' => 'user', 'path' => 'Plans', 'itemType' => 'folder',
			'sharedWith' => 'bob', 'sharedWithName' => 'Bob', 'permissions' => ['read', 'update'],
			'expiration' => '2030-01-10', 'note' => '', 'owner' => 'alice', 'sharedBy' => 'alice', 'url' => null,
		], $items[0]);
		$this->assertSame(['link', 'Report.pdf', 'file', null, ['read'], 'https://cloud.example.com/s/AbC123'], [$items[1]['type'], $items[1]['path'], $items[1]['itemType'], $items[1]['sharedWith'], $items[1]['permissions'], $items[1]['url']]);
		$this->assertStringNotContainsString('secret', json_encode($items, JSON_THROW_ON_ERROR));
	}

	public function testListSharesWithMeUsesTheTargetPath(): void {
		$this->manager->expects($this->exactly(2))->method('getSharedWith')->willReturnCallback(fn (string $user, int $type): array => $type === IShare::TYPE_USER
			? [$this->share(50, IShare::TYPE_USER, 'Theirs/Budget', 'alice', 1, 'carol', 'carol')]
			: []);
		$items = $this->call('list_shares', ['direction' => 'with_me'])['structuredContent']['items'];
		$this->assertSame(['Budget', 'carol', 'alice'], [$items[0]['path'], $items[0]['owner'], $items[0]['sharedWith']]);
	}

	public function testListSharesOfAPath(): void {
		$plans = $this->node('Plans');
		$this->manager->method('getSharesBy')->willReturnCallback(fn (string $user, int $type, ?Node $node): array => $node === $plans && $type === IShare::TYPE_USER ? [$this->share(42, IShare::TYPE_USER, 'Plans')] : []);
		$this->assertSame(['ocinternal:42'], array_column($this->call('list_shares', ['path' => 'Plans'])['structuredContent']['items'], 'id'));
		$this->assertRefused('Not found: /Nope', 'list_shares', ['path' => 'Nope']);
		$this->assertRefused('direction must be by_me or with_me', 'list_shares', ['direction' => 'sideways']);
	}

	public function testShareAFolderWithAUser(): void {
		$plans = $this->node('Plans');
		$created = new \stdClass();
		$this->manager->method('newShare')->willReturnCallback(fn (): IShare => $this->blank($created));
		$this->manager->expects($this->once())->method('createShare')->willReturnCallback(function (IShare $share): IShare {
			$this->locks[] = 'create';
			return $this->share(60, IShare::TYPE_USER, 'Plans', 'bob', $share->getPermissions(), expiration: '2030-01-10');
		});
		$result = $this->call('share', ['path' => '/Plans', 'shareType' => 'user', 'shareWith' => 'bob', 'permissions' => ['update'], 'expiration' => '2030-01-10', 'note' => 'For review'])['structuredContent'];
		$this->assertSame([$plans, IShare::TYPE_USER, 'bob', 'alice', Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE, '2030-01-10', 'For review'], [$created->node, $created->shareType, $created->sharedWith, $created->sharedBy, $created->permissions, $created->expiration?->format('Y-m-d'), $created->note]);
		$this->assertSame(['lock:Plans:' . ILockingProvider::LOCK_SHARED, 'create', 'unlock:Plans:' . ILockingProvider::LOCK_SHARED], $this->locks);
		$this->assertSame(['ocinternal:60', ['read', 'update']], [$result['id'], $result['permissions']]);
	}

	public function testDefaultPermissionsAndTheFileRule(): void {
		$this->node('Report.pdf', false);
		$this->node('Plans');
		$made = [];
		$this->manager->method('newShare')->willReturnCallback(function () use (&$made): IShare {
			$made[] = $record = new \stdClass();
			return $this->blank($record);
		});
		$this->manager->method('createShare')->willReturnCallback(fn (IShare $share): IShare => $this->share(61, IShare::TYPE_GROUP, 'Plans', 'staff', $share->getPermissions()));
		$this->call('share', ['path' => 'Plans', 'shareType' => 'group', 'shareWith' => 'staff']);
		$this->call('share', ['path' => 'Report.pdf', 'shareType' => 'group', 'shareWith' => 'staff', 'permissions' => ['read', 'update', 'create', 'delete', 'share']]);
		$this->assertSame(Constants::PERMISSION_ALL, $made[0]->permissions);
		$this->assertSame(Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE | Constants::PERMISSION_SHARE, $made[1]->permissions);
	}

	public function testNextcloudsRefusalsReachTheClient(): void {
		$this->node('Plans');
		$this->manager->method('newShare')->willReturnCallback(fn (): IShare => $this->blank(new \stdClass()));
		$this->manager->method('createShare')->willReturnOnConsecutiveCalls(
			$this->throwException(new \InvalidArgumentException('Share recipient is not a valid user')),
			$this->throwException(new GenericShareException('internal', 'Sharing is restricted to group members')),
			$this->throwException(new AlreadySharedException('Path is already shared with this group', $this->createMock(IShare::class))),
		);
		$this->assertRefused('Share recipient is not a valid user', 'share', ['path' => 'Plans', 'shareType' => 'user', 'shareWith' => 'nosuchuser']);
		$this->assertRefused('Sharing is restricted to group members', 'share', ['path' => 'Plans', 'shareType' => 'user', 'shareWith' => 'carol']);
		$this->assertRefused('Path is already shared with this group', 'share', ['path' => 'Plans', 'shareType' => 'group', 'shareWith' => 'staff']);
		$this->assertSame(3, count(array_filter($this->locks, static fn (string $l): bool => str_starts_with($l, 'unlock:'))));
	}

	public function testShareRefusesLinksTheHomeFolderAndBadInput(): void {
		$this->manager->expects($this->never())->method('createShare');
		$this->assertRefused('shareType must be user or group', 'share', ['path' => 'Plans', 'shareType' => 'link', 'shareWith' => 'x']);
		$this->assertRefused('Refusing to share the whole home folder', 'share', ['path' => '/', 'shareType' => 'user', 'shareWith' => 'bob']);
		$this->node('Plans');
		$this->assertRefused('permissions must be a list of read, update, create, delete and share', 'share', ['path' => 'Plans', 'shareType' => 'user', 'shareWith' => 'bob', 'permissions' => ['all']]);
		$this->assertRefused('expiration must be a date, YYYY-MM-DD', 'share', ['path' => 'Plans', 'shareType' => 'user', 'shareWith' => 'bob', 'expiration' => 'tomorrow']);
	}

	public function testUpdateOnlyTheGivenFields(): void {
		$share = $this->share(42, IShare::TYPE_USER, 'Plans', 'bob', 3, expiration: '2030-01-10');
		$this->manager->method('getShareById')->with('ocinternal:42')->willReturn($share);
		$share->expects($this->once())->method('setPermissions')->with(Constants::PERMISSION_READ);
		$share->expects($this->once())->method('setExpirationDate')->with(null);
		$share->expects($this->never())->method('setNote');
		$this->manager->expects($this->once())->method('updateShare')->with($share)->willReturn($share);
		$this->call('update_share', ['id' => 'ocinternal:42', 'permissions' => ['read'], 'expiration' => '']);
		$this->assertRefused('Give at least one field to change', 'update_share', ['id' => 'ocinternal:42']);
	}

	public function testOnlyTheOwnerOrSharerMayChangeOrRemove(): void {
		$theirs = $this->share(50, IShare::TYPE_USER, 'Budget', 'alice', 1, 'carol', 'carol');
		$mine = $this->share(42, IShare::TYPE_USER, 'Plans');
		$this->manager->method('getShareById')->willReturnCallback(static fn (string $id): IShare => match ($id) {
			'ocinternal:50' => $theirs,
			'ocinternal:42' => $mine,
			default => throw new ShareNotFound(),
		});
		$this->manager->expects($this->never())->method('updateShare');
		$this->manager->expects($this->once())->method('deleteShare')->with($mine);
		$this->assertRefused('Not found: share ocinternal:50', 'unshare', ['id' => 'ocinternal:50']);
		$this->assertRefused('Not found: share ocinternal:50', 'update_share', ['id' => 'ocinternal:50', 'note' => 'x']);
		$this->assertRefused('Not found: share ocinternal:99', 'unshare', ['id' => 'ocinternal:99']);
		$this->assertRefused('Not found: share 42', 'unshare', ['id' => '42']);
		$this->assertSame(['unshared' => 'ocinternal:42'], $this->call('unshare', ['id' => 'ocinternal:42'])['structuredContent']);
	}

	public function testExpirationIsADayInTheUsersZone(): void {
		$this->userZone = 'America/New_York';
		// Stored as midnight in New York, which is 05:00 UTC.
		$share = $this->share(42, IShare::TYPE_USER, 'Plans', 'bob', 3, expiration: '2030-01-10T05:00:00+00:00');
		$this->manager->method('getShareById')->willReturn($share);
		$this->manager->method('getSharesBy')->willReturnCallback(static fn (string $user, int $type): array => $type === IShare::TYPE_USER ? [$share] : []);
		$set = null;
		$share->method('setExpirationDate')->willReturnCallback(function (?\DateTime $date) use (&$set, $share): IShare {
			$set = $date;
			return $share;
		});
		$this->manager->method('updateShare')->willReturn($share);
		$this->assertSame('2030-01-10', $this->call('list_shares')['structuredContent']['items'][0]['expiration']);
		$this->call('update_share', ['id' => 'ocinternal:42', 'expiration' => '2030-01-10']);
		$this->assertSame('2030-01-10T00:00:00-05:00', $set?->format('c'));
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
			'list_shares' => [false, ['items[].note', 'items[].path', 'items[].sharedWithName']],
			'share' => [true, []],
			'update_share' => [true, ['note']],
		], $marks);
	}
}
