<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Files;

use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolResult;
use OCA\Chorus\Providers\Files\FilesToolProvider;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\IDateTimeZone;
use OCP\IPreview;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * files_view_image (spec: files-provider).
 */
class ImageViewTest extends TestCase {
	private Folder&MockObject $home;
	private IPreview&MockObject $previews;
	private FilesToolProvider $provider;
	private ToolContext $context;
	/** @var list<int> the sides asked of IPreview, in order */
	private array $asked = [];

	protected function setUp(): void {
		$this->home = $this->createMock(Folder::class);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($this->home);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->context = new ToolContext($user);
		$this->previews = $this->createMock(IPreview::class);
		$this->provider = new FilesToolProvider($root, $this->createMock(IUserManager::class), $this->createMock(IDateTimeZone::class), $this->previews);
	}

	public function testReturnsThePreviewAsAnImage(): void {
		$this->image();
		$this->previewsBySide([1568 => self::png(1200, 800)]);

		$this->assertSame(['content' => [['type' => 'image', 'data' => base64_encode(self::png(1200, 800)), 'mimeType' => 'image/png']]], $this->view()->toArray());
		$this->assertSame([1568], $this->asked);
	}

	public function testKeepsTheAspectRatio(): void {
		$this->image();
		$this->previews->expects($this->once())->method('getPreview')
			->with($this->anything(), 1568, 1568, false, IPreview::MODE_FILL)
			->willReturn($this->preview(self::png(1568, 20)));

		$this->assertFalse($this->view()->isError());
	}

	public function testTheMimeTypeIsThatOfThePreviewNotOfTheFile(): void {
		$this->image('image/bmp');
		$this->previewsBySide([1568 => self::gif(10, 10)]);

		$this->assertSame('image/gif', $this->view()->toArray()['content'][0]['mimeType']);
	}

	/** @return array<string, array{string}> */
	public static function tooLarge(): array {
		return [
			'too wide' => [self::png(1569, 10)],
			'too tall' => [self::png(10, 1569)],
			'too many bytes' => [self::png(1000, 1000, 1048577)],
		];
	}

	#[DataProvider('tooLarge')]
	public function testRetriesSmaller(string $large): void {
		$this->image();
		$this->previewsBySide([1568 => $large, 1024 => self::png(1024, 768)]);

		$this->assertSame(base64_encode(self::png(1024, 768)), $this->view()->toArray()['content'][0]['data']);
		$this->assertSame([1568, 1024], $this->asked);
	}

	public function testSaysWhenOnlyTheSmallestPreviewFits(): void {
		$this->image();
		$large = self::png(1024, 768, 1048577);
		$this->previewsBySide([1568 => $large, 1024 => $large, 256 => self::png(256, 192)]);

		$content = $this->view()->toArray()['content'];
		$this->assertSame(base64_encode(self::png(256, 192)), $content[0]['data']);
		$this->assertSame('This copy is only 256 x 192 pixels, because larger ones have more than 1048576 bytes. Small details are lost.', $content[1]['text']);
	}

	public function testExactlyTheLimitsIsAllowed(): void {
		$this->image();
		$this->previewsBySide([1568 => self::png(1568, 1568, 1048576)]);

		$this->assertFalse($this->view()->isError());
	}

	public function testDoesNotLoadAPreviewWithTooManyBytes(): void {
		$this->image();
		$large = $this->createMock(ISimpleFile::class);
		$large->method('getSize')->willReturn(1048577);
		$large->expects($this->never())->method('getContent');
		$this->previews->method('getPreview')->willReturn($large);

		$this->assertTrue($this->view()->isError());
	}

	public function testNeverSendsTheOriginalWhenEveryPreviewIsTooLarge(): void {
		$file = $this->image();
		$file->expects($this->never())->method('getContent');
		$file->expects($this->never())->method('fopen');
		$large = self::png(256, 256, 1048577);
		$this->previewsBySide([1568 => $large, 1024 => $large, 256 => $large]);

		$this->assertError('Every preview of /a.png is larger than 1568 pixels or 1048576 bytes.');
		$this->assertSame([1568, 1024, 256], $this->asked);
	}

	/** @return array<string, array{string}> */
	public static function notImages(): array {
		return ['text' => ['text/plain'], 'PDF' => ['application/pdf'], 'video' => ['video/mp4']];
	}

	#[DataProvider('notImages')]
	public function testRefusesAFileThatIsNotAnImage(string $mimetype): void {
		$this->image($mimetype);
		$this->previews->expects($this->never())->method('getPreview');

		$this->assertError('Not an image: /a.png has the type ' . $mimetype . '. To read a text file, use files_read.');
	}

	public function testRefusesAFolder(): void {
		$this->home->method('get')->willReturn($this->createMock(Folder::class));

		$this->assertError('Not a file: /a.png');
	}

	public function testAMissingFile(): void {
		$this->home->method('get')->willThrowException(new NotFoundException());

		$this->assertError('Not found: /a.png');
	}

	public function testRefusesAShareWhoseContentTheUserMayNotSee(): void {
		$share = $this->createMock(IShare::class);
		$share->method('canSeeContent')->willReturn(false);
		$storage = $this->createMock(ISharedStorage::class);
		$storage->method('instanceOfStorage')->willReturnCallback(static fn (string $class): bool => $class === ISharedStorage::class);
		$storage->method('getShare')->willReturn($share);
		$this->image(storage: $storage);
		$this->previews->expects($this->never())->method('getPreview');

		$this->assertError('Not permitted: /a.png');
	}

	public function testRefusesAFileTheUserMayNotRead(): void {
		$this->image(readable: false);
		$this->previews->expects($this->never())->method('getPreview');

		$this->assertError('Not permitted: /a.png');
	}

	public function testPreviewsTurnedOff(): void {
		$this->image(providers: []);

		$this->assertError('Previews are turned off on this Nextcloud, so it cannot show images. An administrator can turn them on.');
	}

	public function testNoPreviewProviderForTheType(): void {
		$this->image('image/heic', supported: false);

		$this->assertError('This Nextcloud makes no previews of image/heic files, so it cannot show /a.png.');
	}

	public function testNoPreviewAvailableForTheFile(): void {
		$this->image(available: false);

		$this->assertError('No preview is available for /a.png. Previews may be turned off for the storage it is on.');
	}

	/** @return array<string, array{\Exception}> */
	public static function failures(): array {
		return ['no provider could read it' => [new NotFoundException()], 'invalid image' => [new \InvalidArgumentException()], 'the stored preview cannot be read' => [new NotPermittedException()]];
	}

	#[DataProvider('failures')]
	public function testADamagedFile(\Exception $failure): void {
		$this->image();
		$this->previews->method('getPreview')->willThrowException($failure);

		$this->assertError('Could not make a preview of /a.png. The file may be damaged, or too large for Nextcloud to preview.');
	}

	/** @return array<string, array{string}> */
	public static function unusablePreviews(): array {
		return ['not an image' => ['hello'], 'empty' => [''], 'a type clients cannot show' => ["BM" . str_repeat("\0", 12) . pack('VVVvv', 40, 5, 5, 1, 24) . str_repeat("\0", 24)]];
	}

	#[DataProvider('unusablePreviews')]
	public function testRefusesAPreviewClientsCannotShow(string $data): void {
		$this->image();
		$this->previewsBySide([1568 => $data]);

		$this->assertError('The preview of /a.png is not a PNG, JPEG, WebP or GIF image, so it cannot be shown.');
	}

	private function view(): ToolResult {
		return $this->provider->callTool('view_image', ['path' => 'a.png'], $this->context);
	}

	private function assertError(string $message): void {
		$this->assertSame(['content' => [['type' => 'text', 'text' => $message]], 'isError' => true], $this->view()->toArray());
	}

	/**
	 * Puts a file at a.png in the home folder, and says what IPreview knows about it.
	 *
	 * @param array<string, list<\Closure>> $providers
	 */
	private function image(
		string $mimetype = 'image/png',
		?IStorage $storage = null,
		bool $readable = true,
		array $providers = ['/image\/.*/' => []],
		bool $supported = true,
		bool $available = true,
	): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getMimetype')->willReturn($mimetype);
		$file->method('isReadable')->willReturn($readable);
		$file->method('getStorage')->willReturn($storage ?? $this->createMock(IStorage::class));
		$this->home->method('get')->with('a.png')->willReturn($file);
		$this->previews->method('getProviders')->willReturn($providers);
		$this->previews->method('isMimeSupported')->with($mimetype)->willReturn($supported);
		$this->previews->method('isAvailable')->willReturn($available);
		return $file;
	}

	/**
	 * @param array<int, string> $previews image data per requested side
	 */
	private function previewsBySide(array $previews): void {
		$this->previews->method('getPreview')->willReturnCallback(function (File $file, int $width, int $height) use ($previews): ISimpleFile {
			$this->assertSame($width, $height);
			$this->asked[] = $width;
			return $this->preview($previews[$width]);
		});
	}

	private function preview(string $data): ISimpleFile {
		$preview = $this->createMock(ISimpleFile::class);
		$preview->method('getSize')->willReturn(strlen($data));
		$preview->method('getContent')->willReturn($data);
		return $preview;
	}

	/**
	 * The start of a PNG file, enough to tell its type and dimensions, padded to $bytes.
	 */
	private static function png(int $width, int $height, int $bytes = 33): string {
		return str_pad("\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0) . "\0\0\0\0", $bytes, "\0");
	}

	private static function gif(int $width, int $height): string {
		return 'GIF89a' . pack('vvCCC', $width, $height, 0, 0, 0) . ';';
	}
}
