<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Versions;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Providers\Versions\VersionsToolProvider;
use OCA\Chorus\Tools\SchemaValidator;
use OCA\Files_Versions\Versions\IMetadataVersion;
use OCA\Files_Versions\Versions\IVersion;
use OCA\Files_Versions\Versions\IVersionManager;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IDateTimeZone;
use OCP\IUser;
use OCP\Lock\LockedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Sabre\DAV\Exception\Forbidden;

class VersionsToolProviderTest extends TestCase {
	private const OLDEST = 1700000000;
	private const OLD = 1700001000;
	private const NOW = 1700002000;

	private IVersionManager&MockObject $versions;
	private Folder&MockObject $home;
	private VersionsToolProvider $provider;
	private ToolContext $context;
	/** @var list<IVersion> what the backend holds for notes.md */
	private array $held = [];
	/** Modification time and ETag of notes.md, as Nextcloud would report them now. */
	private int $mtime = self::NOW;
	private string $etag = 'before';
	/** @var list<string|int> revisions rolled back to */
	private array $rolledBack = [];

	protected function setUp(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);

		$this->home = $this->createMock(Folder::class);
		$this->home->method('get')->willReturnCallback(fn (string $path) => match ($path) {
			'notes.md', 'Documents/notes.md' => $this->file(),
			'Documents' => $this->createMock(Folder::class),
			default => throw new NotFoundException(),
		});
		$this->held = [$this->version(self::OLDEST), $this->version(self::NOW), $this->version(self::OLD)];
		$this->versions = $this->createMock(IVersionManager::class);
		$this->versions->method('getVersionsForFile')->willReturnCallback(fn (): array => $this->held);

		$this->useVersions($this->versions);
	}

	private function useVersions(IVersionManager $versions): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($this->home);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new \DateTimeZone('America/Toronto'));
		$this->provider = new VersionsToolProvider($versions, $root, $zone);
	}

	private function file(): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getMTime')->willReturn($this->mtime);
		$file->method('getEtag')->willReturn($this->etag);
		return $file;
	}

	/**
	 * @param array<string, string>|null $metadata null for a backend that keeps no metadata
	 */
	private function version(int $timestamp, int|string|null $revision = null, ?array $metadata = []): IVersion&MockObject {
		$version = $metadata === null
			? $this->createMock(IVersion::class)
			: $this->createMockForIntersectionOfInterfaces([IVersion::class, IMetadataVersion::class]);
		$version->method('getTimestamp')->willReturn($timestamp);
		$version->method('getRevisionId')->willReturn($revision ?? $timestamp);
		$version->method('getSize')->willReturn(12);
		$version->method('getMimeType')->willReturn('text/markdown');
		if ($metadata !== null) {
			$version->method('getMetadataValue')->willReturnCallback(static fn (string $key): ?string => $metadata[$key] ?? null);
		}
		return $version;
	}

	/**
	 * Makes the rollback behave as the default backend does: the replaced content becomes a version
	 * and the file takes the version's modification time.
	 */
	private function rollbackWorks(?bool $result = true, bool $keepsReplaced = true): void {
		$this->versions->method('rollback')->willReturnCallback(function (IVersion $version) use ($result, $keepsReplaced): ?bool {
			$this->rolledBack[] = $version->getRevisionId();
			$this->mtime = $version->getTimestamp();
			$this->etag = 'after';
			if (!$keepsReplaced) {
				$this->held = array_values(array_filter($this->held, static fn (IVersion $held): bool => $held->getTimestamp() !== self::NOW));
			}
			return $result;
		});
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private function assertToolError(string $message, string $tool, array $arguments): void {
		$result = $this->provider->callTool($tool, $arguments, $this->context);
		$this->assertTrue($result->isError());
		$this->assertSame($message, $result->toArray()['content'][0]['text']);
	}

	public function testEverySchemaIsOneChorusCanEnforce(): void {
		$validator = new SchemaValidator();
		foreach ($this->provider->getTools($this->context) as $tool) {
			$this->assertNull($validator->check($tool->inputSchema), $tool->name);
		}
	}

	public function testPublishesTwoToolsWithHonestHints(): void {
		$tools = $this->provider->getTools($this->context);
		$this->assertSame(['list', 'restore'], array_map(static fn (ToolDefinition $tool): string => $tool->name, $tools));
		[$list, $restore] = $tools;
		$this->assertTrue($list->readOnly);
		$this->assertSame(['items[].author', 'items[].label'], $list->untrusted);
		$this->assertTrue($restore->destructive);
		$this->assertFalse($restore->openWorld);
		$this->assertStringContainsString('expire', $restore->description);
	}

	public function testListsVersionsNewestFirstWithoutContent(): void {
		$this->held[0] = $this->version(self::OLDEST, null, ['author' => 'bob', 'label' => 'Draft']);
		$this->versions->expects($this->never())->method('rollback');
		$result = $this->provider->callTool('list', ['path' => '/notes.md'], $this->context);
		$item = static fn (int $time, string $modified, bool $current, ?string $author = null, ?string $label = null): array => [
			'revision' => (string)$time,
			'current' => $current,
			'modified' => $modified,
			'size' => 12,
			'mimetype' => 'text/markdown',
			'author' => $author,
			'label' => $label,
		];
		$this->assertSame(['items' => [
			$item(self::NOW, '2023-11-14T17:46:40-05:00', true),
			$item(self::OLD, '2023-11-14T17:30:00-05:00', false),
			$item(self::OLDEST, '2023-11-14T17:13:20-05:00', false, 'bob', 'Draft'),
		]], $result->toArray()['structuredContent']);
	}

	public function testListsVersionsOfABackendWithoutMetadata(): void {
		$this->held = [$this->version(self::OLD, 'v-abc', null)];
		$items = $this->provider->callTool('list', ['path' => 'notes.md'], $this->context)->toArray()['structuredContent']['items'];
		$this->assertSame('v-abc', $items[0]['revision']);
		$this->assertNull($items[0]['author']);
		$this->assertNull($items[0]['label']);
	}

	public function testAnEmptyLabelIsNoLabel(): void {
		// The web interface saves an empty label when the user clears it.
		$this->held = [$this->version(self::OLD, null, ['label' => ''])];
		$this->assertNull($this->provider->callTool('list', ['path' => 'notes.md'], $this->context)->toArray()['structuredContent']['items'][0]['label']);
	}

	public function testRestoresAVersionAndNamesTheReplacedOne(): void {
		$this->rollbackWorks();
		$result = $this->provider->callTool('restore', ['path' => 'Documents//notes.md', 'revision' => (string)self::OLDEST], $this->context);
		$this->assertSame([self::OLDEST], $this->rolledBack);
		$this->assertSame([
			'path' => '/Documents/notes.md',
			'revision' => (string)self::OLDEST,
			'replacedRevision' => (string)self::NOW,
		], $result->toArray()['structuredContent']);
	}

	public function testSaysWhenNextcloudKeptNoVersionOfTheReplacedContent(): void {
		$this->rollbackWorks(keepsReplaced: false);
		$result = $this->provider->callTool('restore', ['path' => 'notes.md', 'revision' => (string)self::OLD], $this->context);
		$this->assertNull($result->toArray()['structuredContent']['replacedRevision']);
	}

	public function testNamesTheVersionOfASaveMadeWhileRestoring(): void {
		$this->rollbackWorks();
		$saved = self::NOW + 60;
		// Another client saves after the provider listed the versions, before the rollback.
		$versions = $this->createMock(IVersionManager::class);
		$versions->method('getVersionsForFile')->willReturnCallback(function () use ($saved): array {
			$held = $this->held;
			if ($this->rolledBack === [] && $this->mtime !== $saved) {
				$this->mtime = $saved;
				$this->held[] = $this->version($saved);
			}
			return $held;
		});
		$versions->method('rollback')->willReturnCallback(fn (IVersion $version) => $this->versions->rollback($version));
		$this->useVersions($versions);
		$result = $this->provider->callTool('restore', ['path' => 'notes.md', 'revision' => (string)self::OLD], $this->context);
		$this->assertSame((string)$saved, $result->toArray()['structuredContent']['replacedRevision']);
	}

	public function testAFailureAfterTheRollbackDoesNotHideTheRestore(): void {
		$versions = $this->createMock(IVersionManager::class);
		$versions->method('getVersionsForFile')->willReturnCallback(fn (): array => $this->rolledBack === [] ? $this->held : throw new \RuntimeException('database'));
		$versions->method('rollback')->willReturnCallback(fn (IVersion $version) => $this->versions->rollback($version));
		$this->rollbackWorks();
		$this->useVersions($versions);
		$result = $this->provider->callTool('restore', ['path' => 'notes.md', 'revision' => (string)self::OLD], $this->context);
		$this->assertFalse($result->isError());
		$this->assertNull($result->toArray()['structuredContent']['replacedRevision']);
	}

	public function testRestoresAStringRevision(): void {
		$this->held[] = $this->version(self::OLD, 'v-abc');
		$this->rollbackWorks();
		$this->provider->callTool('restore', ['path' => 'notes.md', 'revision' => 'v-abc'], $this->context);
		$this->assertSame(['v-abc'], $this->rolledBack);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function unknownRevisions(): array {
		return ['another time' => ['1600000000'], 'a path' => ['../../bob/files_versions/x.v1'], 'loosely equal' => [self::OLD . '.0'], 'empty' => ['']];
	}

	#[DataProvider('unknownRevisions')]
	public function testRefusesARevisionTheFileDoesNotHave(string $revision): void {
		$this->versions->expects($this->never())->method('rollback');
		$this->assertToolError('Not found: revision ' . $revision . ' of /notes.md', 'restore', ['path' => 'notes.md', 'revision' => $revision]);
	}

	public function testRefusesTheCurrentVersion(): void {
		$this->versions->expects($this->never())->method('rollback');
		$this->assertToolError('Already the current version: ' . self::NOW . ' of /notes.md', 'restore', ['path' => 'notes.md', 'revision' => (string)self::NOW]);
	}

	public function testRestoreWithoutUpdatePermissionIsAToolError(): void {
		$this->versions->method('rollback')->willThrowException(new Forbidden('You cannot restore this version'));
		$this->assertToolError('Not permitted: /notes.md. Restoring a version needs permission to edit the file.', 'restore', ['path' => 'notes.md', 'revision' => (string)self::OLD]);
	}

	public function testRestoreOfALockedFileIsAToolError(): void {
		$this->versions->method('rollback')->willThrowException(new LockedException('/notes.md'));
		$this->assertToolError('File is locked: /notes.md', 'restore', ['path' => 'notes.md', 'revision' => (string)self::OLD]);
	}

	public function testAFailedRollbackIsAToolError(): void {
		$this->versions->method('rollback')->willReturn(false);
		$this->assertToolError('Not restored: Nextcloud could not restore revision ' . self::OLD . ' of /notes.md', 'restore', ['path' => 'notes.md', 'revision' => (string)self::OLD]);
	}

	public function testARollbackThatReportsNothingCountsWhenTheFileChanged(): void {
		$this->rollbackWorks(null);
		$result = $this->provider->callTool('restore', ['path' => 'notes.md', 'revision' => (string)self::OLD], $this->context);
		$this->assertFalse($result->isError());
	}

	public function testARollbackThatReportsNothingAndChangedNothingIsAToolError(): void {
		$this->versions->method('rollback')->willReturn(null);
		$this->assertToolError('Not restored: Nextcloud could not restore revision ' . self::OLD . ' of /notes.md', 'restore', ['path' => 'notes.md', 'revision' => (string)self::OLD]);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function tools(): array {
		return ['list' => ['list'], 'restore' => ['restore']];
	}

	#[DataProvider('tools')]
	public function testRefusesPathsThatAreNotAFile(string $tool): void {
		$this->versions->expects($this->never())->method('getVersionsForFile');
		$this->assertToolError('Not found: /missing.md', $tool, ['path' => 'missing.md', 'revision' => '1']);
		$this->assertToolError('Not a file: /Documents', $tool, ['path' => 'Documents', 'revision' => '1']);
	}

	/**
	 * @return array<string, array{mixed, string}>
	 */
	public static function badPaths(): array {
		return [
			'parent' => ['../bob/files/notes.md', 'path must not contain ".."'],
			'parent inside' => ['Documents/../../bob', 'path must not contain ".."'],
			'NUL byte' => ["notes.md\0", 'path must not contain a NUL byte'],
			'top folder' => ['/', 'path must name a file'],
			'not a string' => [5, 'path must be a string'],
		];
	}

	#[DataProvider('badPaths')]
	public function testRefusesBadPaths(mixed $path, string $message): void {
		$this->home->expects($this->never())->method('get');
		foreach (['list', 'restore'] as $tool) {
			try {
				$this->provider->callTool($tool, ['path' => $path, 'revision' => '1'], $this->context);
				$this->fail('expected a refusal from ' . $tool);
			} catch (InvalidToolArgumentException $e) {
				$this->assertSame($message, $e->getMessage());
			}
		}
	}

	public function testRevisionMustBeAString(): void {
		$this->expectExceptionObject(new InvalidToolArgumentException('revision must be a string'));
		$this->provider->callTool('restore', ['path' => 'notes.md', 'revision' => self::OLD], $this->context);
	}

	public function testUnknownTool(): void {
		$this->expectException(InvalidToolArgumentException::class);
		$this->provider->callTool('delete', ['path' => 'notes.md'], $this->context);
	}
}
