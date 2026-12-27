<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Shares;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\IConfig;
use OCP\IDateTimeZone;
use OCP\IURLGenerator;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use OCP\Share\Exceptions\GenericShareException;
use OCP\Share\Exceptions\ShareNotFound;
use OCP\Share\Exceptions\ShareTokenException;
use OCP\Share\IManager;
use OCP\Share\IShare;

/**
 * File shares, under the files_sharing app.
 *
 * Uses only the public OCP\Share\IManager: createShare() and updateShare() run Nextcloud's own
 * checks (recipient, already shared, expiry policy, and the sharing restrictions). The provider
 * adds what files_sharing's ShareAPIController adds around them: the default permissions, the
 * file rule, a shared lock while the share is created, and that only a share's owner or the user
 * who made it may change or remove it. It creates only user and group shares: a public link
 * would expose files outside Nextcloud's sign-in.
 */
class SharesToolProvider implements IToolProvider {
	private const PERMISSIONS = [
		'read' => Constants::PERMISSION_READ,
		'update' => Constants::PERMISSION_UPDATE,
		'create' => Constants::PERMISSION_CREATE,
		'delete' => Constants::PERMISSION_DELETE,
		'share' => Constants::PERMISSION_SHARE,
	];

	private const TYPES = [
		IShare::TYPE_USER => 'user',
		IShare::TYPE_GROUP => 'group',
		IShare::TYPE_LINK => 'link',
		IShare::TYPE_EMAIL => 'email',
		IShare::TYPE_REMOTE => 'remote',
		IShare::TYPE_REMOTE_GROUP => 'remote',
		IShare::TYPE_CIRCLE => 'team',
		IShare::TYPE_ROOM => 'room',
		IShare::TYPE_DECK => 'deck',
	];

	/** Files_Sharing's internal federated storage class, named as a string: no public API exposes it. */
	private const FEDERATED_STORAGE = 'OCA\Files_Sharing\External\Storage';
	private const CREATABLE =['user' => IShare::TYPE_USER, 'group' => IShare::TYPE_GROUP];

	private \DateTimeZone $zone;

	public function __construct(
		private IManager $shares,
		private IRootFolder $rootFolder,
		private IConfig $config,
		private IURLGenerator $urlGenerator,
		private IDateTimeZone $dateTimeZone,
	) {
	}

	public function getTools(ToolContext $context): array {
		$id = ['type' => 'string', 'minLength' => 1, 'description' => 'Share id from files_sharing_list_shares, for example "ocinternal:42".'];
		$path = ['type' => 'string', 'description' => 'Path of a file or folder in the user\'s files, for example "Plans".'];
		$permissions = ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(self::PERMISSIONS)], 'maxItems' => 5, 'description' => 'What the recipients may do: read (always included), update, create, delete, share. A file takes only read, update and share.'];
		$expiration = ['type' => 'string', 'description' => 'Last day of access, YYYY-MM-DD.'];
		$note = ['type' => 'string', 'maxLength' => 4000, 'description' => 'A note shown to the recipients.'];
		$object = static fn (array $properties, array $required): array => ['type' => 'object', 'properties' => $properties, 'required' => $required];

		return [
			new ToolDefinition(
				'list_shares', 'List shares',
				'List the shares the user made (direction by_me, the default, every type including public links) or the user and group shares made with the user (with_me). Pass path to see the shares of one file or folder. The url of a public link or mail share opens it without signing in: treat it as a secret.',
				$object(['direction' => ['type' => 'string', 'enum' => ['by_me', 'with_me']], 'path' => $path], []),
				readOnly: true,
				untrusted: ['items[].note', 'items[].path', 'items[].sharedWithName'],
				loggedArguments: ['path'],
			),
			new ToolDefinition(
				'share', 'Share with a user or group',
				'Share a file or folder with a user or a group. Nextcloud\'s sharing settings apply. Public links are not created by this tool.',
				$object([
					'path' => $path,
					'shareType' => ['type' => 'string', 'enum' => array_keys(self::CREATABLE)],
					'shareWith' => ['type' => 'string', 'minLength' => 1, 'description' => 'User id or group id.'],
					'permissions' => $permissions,
					'expiration' => $expiration,
					'note' => $note,
				], ['path', 'shareType', 'shareWith']),
				destructive: true,
				openWorld: true,
				loggedArguments: ['path', 'shareType', 'shareWith'],
			),
			new ToolDefinition(
				'update_share', 'Change a share', 'Change a share\'s permissions, expiration (an empty string removes it) or note. Only shares the user owns or made.',
				$object(['id' => $id, 'permissions' => $permissions, 'expiration' => $expiration, 'note' => $note], ['id']),
				destructive: true,
				idempotent: true,
				openWorld: true,
				untrusted: ['note'],
				loggedArguments: ['id'],
			),
			new ToolDefinition(
				'unshare', 'Remove a share', 'Remove a share: its recipients lose access. Only shares the user owns or made.',
				$object(['id' => $id], ['id']),
				destructive: true,
				openWorld: false,
				loggedArguments: ['id'],
			),
		];
	}

	public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
		$userId = $context->getUserId();
		$home = $this->rootFolder->getUserFolder($userId);
		// As ShareAPIController: an expiration is a day in the user's time zone, both ways.
		$this->zone = $this->dateTimeZone->getTimeZone(false, $userId);
		return match ($name) {
			'list_shares' => $this->listShares($userId, $home, $arguments),
			'share' => $this->share($userId, $home, $arguments),
			'update_share' => $this->updateShare($userId, $home, $arguments),
			'unshare' => $this->unshare($userId, $arguments),
			default => throw new InvalidToolArgumentException('Unknown tool: ' . $name),
		};
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function listShares(string $userId, Folder $home, array $arguments): ToolResult {
		$direction = $arguments['direction'] ?? 'by_me';
		if (!in_array($direction, ['by_me', 'with_me'], true)) {
			throw new InvalidToolArgumentException('direction must be by_me or with_me');
		}
		$node = isset($arguments['path']) ? $this->node($home, self::path($arguments['path'])) : null;
		$found = [];
		if ($direction === 'by_me') {
			foreach (array_keys(self::TYPES) as $type) {
				if ($this->shares->shareProviderExists($type)) {
					array_push($found, ...$this->shares->getSharesBy($userId, $type, $node, false, -1));
				}
			}
		} else {
			foreach (self::CREATABLE as $type) {
				array_push($found, ...$this->shares->getSharedWith($userId, $type, $node, -1));
			}
		}
		$items = [];
		foreach ($found as $share) {
			$fields = $this->fields($share, $home, $direction === 'with_me');
			if ($fields !== null) {
				$items[] = $fields;
			}
		}
		return ToolResult::list($items);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function share(string $userId, Folder $home, array $arguments): ToolResult {
		$type = $arguments['shareType'] ?? null;
		if (!is_string($type) || !isset(self::CREATABLE[$type])) {
			throw new InvalidToolArgumentException('shareType must be user or group');
		}
		$with = $arguments['shareWith'] ?? null;
		if (!is_string($with) || trim($with) === '') {
			throw new InvalidToolArgumentException('Missing required argument: shareWith');
		}
		$path = self::path($arguments['path'] ?? null);
		if ($path === '') {
			throw new InvalidToolArgumentException('Refusing to share the whole home folder');
		}
		$node = $this->node($home, $path);
		$permissions = isset($arguments['permissions'])
			? self::permissions($arguments['permissions'])
			// As ShareAPIController: the server's default share permissions.
			: (int)$this->config->getAppValue('core', 'shareapi_default_permissions', (string)Constants::PERMISSION_ALL);

		$share = $this->shares->newShare();
		$share->setNode($node);
		$share->setShareType(self::CREATABLE[$type]);
		$share->setSharedWith($with);
		$share->setSharedBy($userId);
		$share->setPermissions(self::forNode($permissions, $node));
		if (isset($arguments['expiration'])) {
			$share->setExpirationDate($this->date($arguments['expiration']));
		}
		if (isset($arguments['note'])) {
			$share->setNote(self::string($arguments, 'note'));
		}
		$this->inheritAttributes($share, $home, (int)$node->getId(), $userId);

		// As ShareAPIController: hold a shared lock on the node while the share is created.
		try {
			$node->lock(ILockingProvider::LOCK_SHARED);
		} catch (LockedException) {
			throw new InvalidToolArgumentException('File is locked: /' . $path);
		}
		try {
			$created = $this->nextcloud(fn () => $this->shares->createShare($share));
		} finally {
			$node->unlock(ILockingProvider::LOCK_SHARED);
		}
		return ToolResult::data($this->fields($created, $home, false) ?? ['id' => $created->getFullId()]);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function updateShare(string $userId, Folder $home, array $arguments): ToolResult {
		$share = $this->own($userId, $arguments);
		if (!isset($arguments['permissions']) && !array_key_exists('expiration', $arguments) && !isset($arguments['note'])) {
			throw new InvalidToolArgumentException('Give at least one field to change');
		}
		if (isset($arguments['permissions'])) {
			$share->setPermissions(self::forNode(self::permissions($arguments['permissions']), $share->getNode()));
		}
		if (array_key_exists('expiration', $arguments)) {
			$share->setExpirationDate($arguments['expiration'] === '' || $arguments['expiration'] === null ? null : $this->date($arguments['expiration']));
		}
		if (isset($arguments['note'])) {
			$share->setNote(self::string($arguments, 'note'));
		}
		$this->inheritAttributes($share, $this->rootFolder->getUserFolder($share->getSharedBy()), $share->getNodeId(), $share->getSharedBy());
		$updated = $this->nextcloud(fn () => $this->shares->updateShare($share));
		return ToolResult::data($this->fields($updated, $home, false) ?? ['id' => $updated->getFullId()]);
	}

	/**
	 * As ShareAPIController::checkInheritedAttributes, which only the OCS API runs: IManager's
	 * createShare and updateShare skip it. A reshare keeps the "download disabled" and "hide
	 * download" restrictions of the share the sharer received the node through, so Chorus never
	 * widens what the original owner allowed. The sharer's own copy of the node allows download.
	 */
	private function inheritAttributes(IShare $share, Folder $sharerFolder, int $nodeId, string $sharer): void {
		$canDownload = false;
		$hideDownload = true;
		$chosen = $share->getHideDownload();
		foreach ($sharerFolder->getById($nodeId) as $node) {
			if ($node->getOwner()?->getUID() === $sharer) {
				$canDownload = true;
				$hideDownload = $chosen;
				break;
			}
			$storage = $node->getStorage();
			if ($storage->instanceOfStorage(ISharedStorage::class)) {
				$parent = self::sharedStorage($storage)->getShare();
				$hideDownload = $parent->getHideDownload() || $chosen;
				$canDownload = $canDownload || $parent->getAttributes()?->getAttribute('permissions', 'download') !== false;
			} elseif ($storage->instanceOfStorage(self::FEDERATED_STORAGE)) {
				// As Nextcloud: a federated share is expected to allow download.
				$canDownload = true;
				$hideDownload = $chosen;
			}
		}

		if (!$canDownload) {
			$share->setHideDownload(true);
			$attributes = $share->getAttributes() ?? $share->newAttributes();
			$attributes->setAttribute('permissions', 'download', false);
			$share->setAttributes($attributes);
		} else {
			$share->setHideDownload($hideDownload);
		}
	}

	/**
	 * The shared storage inside a node's storage wrappers. No public API unwraps a storage, so this
	 * calls OC\Files\Storage\Wrapper\Wrapper::getInstanceOfStorage, as ShareAPIController does.
	 */
	private static function sharedStorage(IStorage $storage): ISharedStorage {
		if ($storage instanceof ISharedStorage) {
			return $storage;
		}
		$inner = method_exists($storage, 'getInstanceOfStorage') ? $storage->getInstanceOfStorage(ISharedStorage::class) : null;
		if (!$inner instanceof ISharedStorage) {
			throw new \RuntimeException('A shared storage that cannot be unwrapped');
		}
		return $inner;
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function unshare(string $userId, array $arguments): ToolResult {
		$share = $this->own($userId, $arguments);
		$this->nextcloud(fn () => $this->shares->deleteShare($share));
		return ToolResult::data(['unshared' => $share->getFullId()]);
	}

	/**
	 * The share, if the user owns it or made it. As ShareAPIController, anyone else is told it
	 * does not exist.
	 *
	 * @param array<string, mixed> $arguments
	 */
	private function own(string $userId, array $arguments): IShare {
		$id = self::string($arguments, 'id');
		if ($id === null || $id === '') {
			throw new InvalidToolArgumentException('Missing required argument: id');
		}
		$notFound = new InvalidToolArgumentException('Not found: share ' . $id);
		if (!str_contains($id, ':')) {
			throw $notFound;
		}
		try {
			$share = $this->shares->getShareById($id);
		} catch (ShareNotFound) {
			throw $notFound;
		}
		if ($share->getShareOwner() !== $userId && $share->getSharedBy() !== $userId) {
			throw $notFound;
		}
		return $share;
	}

	/**
	 * Runs a share manager call and hands Nextcloud's refusal to the client in Nextcloud's words.
	 *
	 * @template T
	 * @param \Closure(): T $call
	 * @return T
	 */
	private function nextcloud(\Closure $call): mixed {
		try {
			return $call();
		} catch (GenericShareException $e) {
			throw new InvalidToolArgumentException($e->getHint() !== '' ? $e->getHint() : $e->getMessage());
		} catch (ShareTokenException|\InvalidArgumentException $e) {
			throw new InvalidToolArgumentException($e->getMessage());
		}
	}

	private function node(Folder $home, string $path): Node {
		try {
			return $path === '' ? $home : $home->get($path);
		} catch (NotFoundException) {
			throw new InvalidToolArgumentException('Not found: /' . $path);
		}
	}

	/**
	 * @return ?array<string, mixed> null for a share whose file is gone
	 */
	private function fields(IShare $share, Folder $home, bool $withMe): ?array {
		try {
			$node = $share->getNode();
		} catch (NotFoundException) {
			return null;
		}
		// A share made with the user lives where the recipient mounted it; one the user made, at
		// the node's place in the user's files.
		$path = $withMe ? null : $home->getRelativePath($node->getPath());
		$path ??= (string)$share->getTarget();
		$token = $share->getToken();
		$expiration = $share->getExpirationDate();
		return [
			'id' => $share->getFullId(),
			'type' => self::TYPES[$share->getShareType()] ?? 'other',
			'path' => ltrim($path, '/'),
			'itemType' => $node instanceof Folder ? 'folder' : 'file',
			'sharedWith' => $share->getSharedWith(),
			'sharedWithName' => $share->getSharedWithDisplayName() ?? $share->getSharedWith(),
			'permissions' => self::words($share->getPermissions()),
			'expiration' => $expiration === null ? null : \DateTimeImmutable::createFromInterface($expiration)->setTimezone($this->zone)->format('Y-m-d'),
			'note' => (string)$share->getNote(),
			'owner' => $share->getShareOwner(),
			'sharedBy' => $share->getSharedBy(),
			'url' => in_array($share->getShareType(), [IShare::TYPE_LINK, IShare::TYPE_EMAIL], true) && $token
				? $this->urlGenerator->linkToRouteAbsolute('files_sharing.sharecontroller.showShare', ['token' => $token])
				: null,
		];
	}

	/**
	 * @return list<string>
	 */
	private static function words(int $permissions): array {
		return array_keys(array_filter(self::PERMISSIONS, static fn (int $bit): bool => ($permissions & $bit) !== 0));
	}

	private static function permissions(mixed $words): int {
		if (!is_array($words) || !array_is_list($words)) {
			throw new InvalidToolArgumentException('permissions must be a list of read, update, create, delete and share');
		}
		$permissions = 0;
		foreach ($words as $word) {
			if (!is_string($word) || !isset(self::PERMISSIONS[$word])) {
				throw new InvalidToolArgumentException('permissions must be a list of read, update, create, delete and share');
			}
			$permissions |= self::PERMISSIONS[$word];
		}
		return $permissions;
	}

	/**
	 * As ShareAPIController: recipients can always read, and a file has nothing to create or
	 * delete in it.
	 */
	private static function forNode(int $permissions, Node $node): int {
		$permissions |= Constants::PERMISSION_READ;
		if ($node instanceof File) {
			$permissions &= ~(Constants::PERMISSION_CREATE | Constants::PERMISSION_DELETE);
		}
		return $permissions;
	}

	/**
	 * Midnight of the given day in the user's time zone, as ShareAPIController::parseDate().
	 */
	private function date(mixed $value): \DateTime {
		if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			throw new InvalidToolArgumentException('expiration must be a date, YYYY-MM-DD');
		}
		return new \DateTime($value . ' 00:00:00', $this->zone);
	}

	/**
	 * Normalizes a path relative to the user's home, as the Files provider does.
	 */
	private static function path(mixed $path): string {
		if (!is_string($path)) {
			throw new InvalidToolArgumentException($path === null ? 'Missing required argument: path' : 'path must be a string');
		}
		$segments = array_values(array_filter(explode('/', $path), static fn (string $s): bool => $s !== '' && $s !== '.'));
		if (in_array('..', $segments, true) || str_contains($path, "\0")) {
			throw new InvalidToolArgumentException('path must not contain ".." or a NUL byte');
		}
		return implode('/', $segments);
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function string(array $arguments, string $key): ?string {
		$value = $arguments[$key] ?? null;
		if ($value !== null && !is_string($value)) {
			throw new InvalidToolArgumentException($key . ' must be a string');
		}
		return $value;
	}
}
