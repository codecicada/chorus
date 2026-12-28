<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Files\Documents;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\ToolResult;
use OCA\Chorus\Providers\Files\Documents\DocumentReader;
use OCA\Chorus\Providers\Files\Documents\Package;
use OCA\Chorus\Tests\Unit\Providers\Files\UnsizedStream;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\GenericFileException;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;
use OCP\Files\Storage\IStorage;
use OCP\ITempManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentReaderTest extends TestCase {
	/** @var list<string> every temporary file the reader asked for */
	private array $temporary = [];

	protected function tearDown(): void {
		// Every test, those with an error included, leaves nothing behind.
		foreach ($this->temporary as $file) {
			$this->assertFileDoesNotExist($file);
		}
	}

	public function testReadsParagraphsAndTablesOfDocx(): void {
		$bytes = TestDocuments::docx(
			'<w:p><w:pPr><w:tabs><w:tab w:val="left"/></w:tabs></w:pPr><w:r><w:t>Héllo</w:t></w:r><w:r><w:t xml:space="preserve"> </w:t></w:r><w:r><w:t>world</w:t><w:tab/><w:t>1 &lt; 2</w:t><w:br/><w:t>next</w:t></w:r></w:p>'
			. '<w:p/><w:p/><w:p/>'
			. '<w:tbl><w:tr><w:tc><w:p><w:r><w:t>A1</w:t></w:r></w:p><w:p><w:r><w:t>more</w:t></w:r></w:p></w:tc><w:tc><w:p/></w:tc><w:tc><w:p><w:r><w:t>C1</w:t></w:r></w:p></w:tc></w:tr>'
			. '<w:tr><w:tc><w:tbl><w:tr><w:tc><w:p><w:r><w:t>in</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>ner</w:t></w:r></w:p></w:tc></w:tr></w:tbl><w:p/></w:tc><w:tc><w:p><w:r><w:t>B2</w:t></w:r></w:p></w:tc></w:tr></w:tbl>'
			. '<w:p><w:r><w:t>end</w:t></w:r></w:p>',
		);

		$this->assertSame(
			['path' => '/a.docx', 'type' => 'docx', 'part' => 1, 'parts' => 1, 'text' => "Héllo world\t1 < 2\nnext\n\nA1 more\t\tC1\nin ner\tB2\nend"],
			$this->read($bytes, 'a.docx')->toArray()['structuredContent'],
		);
	}

	public function testLeavesOutTextThatIsNotPartOfTheDocxAsItReads(): void {
		$bytes = TestDocuments::docx(
			'<w:p><w:r><w:t>keep</w:t></w:r><w:del><w:r><w:delText>deleted</w:delText></w:r></w:del><w:moveFrom><w:r><w:t>moved</w:t></w:r></w:moveFrom>'
			. '<w:r><w:instrText>PAGE</w:instrText></w:r><w:ins><w:r><w:t> added</w:t></w:r></w:ins></w:p>'
			. '<w:p><w:r><w:t>before</w:t></w:r><w:r><mc:AlternateContent><mc:Choice><w:p><w:r><w:t>box</w:t></w:r></w:p></mc:Choice><mc:Fallback><w:p><w:r><w:t>box</w:t></w:r></w:p></mc:Fallback></mc:AlternateContent></w:r></w:p>',
		);

		$this->assertSame("keep added\nbefore\nbox", $this->text($bytes));
	}

	public function testReadsSheetsOfXlsxInOrder(): void {
		$bytes = TestDocuments::xlsx(
			[
				'Budget' => '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="s"><v>1</v></c></row>'
					. '<row r="2"><c r="A2"><v>1.5</v></c><c r="B2"><f>A2*2</f><v>3</v></c><c r="C2" t="str"><f>A1</f><v>text result</v></c><c r="D2"><f>SUM(A2)</f></c></row>'
					. '<row r="9"><c r="A9" t="b"><v>1</v></c><c r="B9" t="e"><v>#DIV/0!</v></c><c r="C9" t="inlineStr"><is><t>in</t><t>line</t></is></c><c r="D9" t="s"><v>7</v></c></row>',
				'Empty' => '',
				'Last &amp; least' => '<row><c><v>7</v></c><c><v>8</v></c></row>',
			],
			'<si><t>Name</t></si><si><r><t>Rich</t></r><r><t xml:space="preserve"> text</t></r><rPh><t>aid</t></rPh></si>',
		);

		$this->assertSame(
			"Sheet: Budget\nName\t\tRich text\n1.5\t3\ttext result\t=SUM(A2)\n\nTRUE\t#DIV/0!\tinline\n\nSheet: Empty\n\nSheet: Last & least\n7\t8",
			$this->text($bytes),
		);
	}

	public function testAnEmptyFormulaResultIsAnEmptyCell(): void {
		$bytes = TestDocuments::xlsx(['S' => '<row><c t="str"><f>IF(B1="","",B1)</f><v></v></c><c><v>1</v></c><c><f>A1</f><v/></c></row>']);

		$this->assertSame("Sheet: S\n\t1\t=A1", $this->text($bytes));
	}

	public function testANamespacePrefixIsNotACellReference(): void {
		$bytes = TestDocuments::xlsx(['S' => '<row><c xmlns:r="urn:r" r="C1"><v>5</v></c></row>']);

		$this->assertSame("Sheet: S\n\t\t5", $this->text($bytes));
	}

	/** @return array<string, array{string, string, string}> */
	public static function dates(): array {
		return [
			'date' => ['46379', 'yyyy\-mm\-dd', '2026-12-23'],
			'date and time' => ['46379.5', 'd/m/yy h:mm', '2026-12-23 12:00:00'],
			'rounds to a second' => ['46379.999999', 'd/m/yy h:mm', '2026-12-24'],
			'month only' => ['46379', 'mmm', '2026-12-23'],
			'time' => ['0.75', 'h:mm AM/PM', '18:00:00'],
			'more than a day' => ['1.5', '[h]:mm', '36:00:00'],
			'first day' => ['1', 'd/m/yy', '1900-01-01'],
			'the day that never was' => ['60', 'd/m/yy', '1900-02-29'],
			'the day after' => ['61', 'd/m/yy', '1900-03-01'],
			'last day' => ['2958465', 'd/m/yy', '9999-12-31'],
			'out of range' => ['2958466', 'd/m/yy', '2958466'],
			'negative' => ['-1', 'd/m/yy', '-1'],
			'plain number' => ['46379', '0.00', '46379'],
			'letters in quotes' => ['5', '0 &quot;days&quot;', '5'],
			'letters in brackets' => ['5', '[Red]0;[$USD-409]0', '5'],
			'general' => ['5', 'General', '5'],
		];
	}

	#[DataProvider('dates')]
	public function testReadsXlsxDates(string $value, string $format, string $expected): void {
		$styles = "\n<numFmts>\n<numFmt numFmtId=\"164\" formatCode=\"" . $format . "\"/>\n</numFmts><cellStyleXfs><xf numFmtId=\"0\"/></cellStyleXfs><cellXfs>\n<xf numFmtId=\"0\"/><xf numFmtId=\"164\"/><xf numFmtId=\"14\"/></cellXfs>";
		$bytes = TestDocuments::xlsx(['S' => '<row><c s="1"><v>' . $value . '</v></c><c s="0"><v>46379</v></c><c s="2"><v>46379</v></c></row>'], styles: $styles);

		$this->assertSame("Sheet: S\n" . $expected . "\t46379\t2026-12-23", $this->text($bytes));
	}

	public function testReadsXlsxDatesThatCountFrom1904(): void {
		$bytes = TestDocuments::xlsx(['S' => '<row><c s="0"><v>0</v></c><c s="0"><v>44917</v></c></row>'], styles: '<cellXfs><xf numFmtId="14"/></cellXfs>', properties: '<workbookPr date1904="1"/><extLst><ext><workbookPr chartTrackingRefBase="1"/></ext></extLst>');

		$this->assertSame("Sheet: S\n1904-01-01\t2026-12-23", $this->text($bytes));
	}

	public function testReadsSlidesInThePresentationsOrder(): void {
		$paragraph = static fn (string $text): string => '<a:p><a:r><a:rPr/><a:t>' . $text . '</a:t></a:r></a:p>';
		$bytes = TestDocuments::pptx([
			2 => $paragraph('Second file') . '<a:tbl><a:tr><a:tc><a:txBody>' . $paragraph('a') . '</a:txBody></a:tc><a:tc><a:txBody>' . $paragraph('b') . '</a:txBody></a:tc></a:tr></a:tbl>',
			10 => '',
			1 => '<a:p><a:r><a:t>First</a:t></a:r><a:br/><a:r><a:t>file</a:t></a:r></a:p>',
		]);

		$this->assertSame("Slide 1\nSecond file\na\tb\n\nSlide 2\n\nSlide 3\nFirst\nfile", $this->text($bytes));
	}

	public function testLeavesOutTheFooterOfASlide(): void {
		$shape = static fn (string $placeholder, string $text): string => '<p:sp><p:nvSpPr><p:nvPr>' . $placeholder . '</p:nvPr></p:nvSpPr><p:txBody><a:p><a:r><a:t>' . $text . '</a:t></a:r></a:p></p:txBody></p:sp>';
		$pptx = TestDocuments::pptx([1 => $shape('<p:ph type="title"/>', 'Title') . $shape('<p:ph type="ftr"/>', 'Footer') . $shape('<p:ph type="sldNum"/>', '1') . $shape('', 'Body')]);
		$odp = TestDocuments::odf('odp', '<drawing:page><drawing:frame presentation:class="title"><text:p>Title</text:p></drawing:frame><drawing:frame presentation:class="footer"><text:p>Footer</text:p></drawing:frame><text:p>Body</text:p></drawing:page>');

		$this->assertSame("Slide 1\nTitle\nBody", $this->text($pptx));
		$this->assertSame("Slide 1\nTitle\nBody", $this->text($odp));
	}

	public function testReadsRepeatedCellsAndRowsOfAnOdtTable(): void {
		$bytes = TestDocuments::odf('odt', '<table:table><table:table-row table:number-rows-repeated="2"><table:table-cell table:number-columns-repeated="3"><text:p>x</text:p></table:table-cell><table:table-cell><text:p>y</text:p></table:table-cell></table:table-row></table:table>');

		$this->assertSame("x\tx\tx\ty\nx\tx\tx\ty", $this->text($bytes));
	}

	public function testADrawingOverASheetIsNotPartOfACell(): void {
		$bytes = TestDocuments::odf('ods', '<table:table table:name="S"><table:shapes><drawing:frame><text:p>a</text:p></drawing:frame></table:shapes><table:table-row><table:table-cell><text:p>42</text:p><drawing:custom-shape><text:p>Shape</text:p></drawing:custom-shape><drawing:frame><text:p>box</text:p></drawing:frame></table:table-cell></table:table-row></table:table>');

		$this->assertSame("Sheet: S\n42", $this->text($bytes));
	}

	public function testReadsOdt(): void {
		$bytes = TestDocuments::odf('odt',
			'<text:tracked-changes><text:p>deleted</text:p></text:tracked-changes><text:h>Title</text:h>'
			. "<text:p>One<text:s text:c=\"2\"/>two\n   three<text:tab/><text:span>x</text:span> <text:span>y</text:span><text:line-break/>z<text:note><text:note-body><text:p>note</text:p></text:note-body></text:note>"
			. '<office:annotation><text:p>comment</text:p></office:annotation><text:title>field</text:title><drawing:frame><svg:title>alt</svg:title><svg:desc>alt</svg:desc></drawing:frame></text:p>'
			. '<text:list><text:list-item><text:p>item</text:p></text:list-item></text:list>'
			. '<table:table><table:table-row><table:table-cell><text:p>a</text:p><text:p>b</text:p></table:table-cell><table:covered-table-cell/><table:table-cell><text:p>c</text:p></table:table-cell></table:table-row></table:table>',
		);

		$this->assertSame("Title\nOne  two three\tx y\nzfield\nitem\na b\t\tc", $this->text($bytes));
	}

	public function testReadsOdsWithRepeatedCellsAndRows(): void {
		$bytes = TestDocuments::odf('ods',
			'<table:table table:name="Data"><table:table-column/>'
			. '<table:table-row table:number-rows-repeated="2"><table:table-cell table:number-columns-repeated="2"><text:p>x</text:p></table:table-cell><table:table-cell table:number-columns-repeated="2"/><table:table-cell office:value-type="date" office:date-value="2026-12-23"><office:annotation><text:p>comment</text:p></office:annotation><text:p>23 Dec</text:p></table:table-cell><table:table-cell table:number-columns-repeated="16379"/></table:table-row>'
			. '<table:table-row table:number-rows-repeated="1048570"><table:table-cell table:number-columns-repeated="16384"/></table:table-row>'
			. '<table:table-row><table:table-cell office:value-type="float" office:value="4.5"/></table:table-row></table:table>'
			. '<table:table table:name="Next"/>',
		);

		$this->assertSame("Sheet: Data\nx\tx\t\t\t23 Dec\nx\tx\t\t\t23 Dec\n\n4.5\n\nSheet: Next", $this->text($bytes));
	}

	public function testReadsOdpSlidesWithoutSpeakerNotes(): void {
		$bytes = TestDocuments::odf('odp',
			'<drawing:page><drawing:frame><drawing:text-box><text:p>Hello</text:p></drawing:text-box></drawing:frame><presentation:notes><text:p>secret</text:p></presentation:notes></drawing:page>'
			. '<drawing:page><text:p>Bye</text:p></drawing:page>',
		);

		$this->assertSame("Slide 1\nHello\n\nSlide 2\nBye", $this->text($bytes));
	}

	public function testFindsPartsWithoutCase(): void {
		$main = static fn (string $text): string => '<w:document xmlns:w="urn:w"><w:p><w:r><w:t>' . $text . '</w:t></w:r></w:p></w:document>';
		$entries = TestDocuments::ooxml('docx', $main('exact'));
		$others = ['Word/Document.xml' => $main('first'), 'WORD/DOCUMENT.XML' => $main('second')];

		$this->assertSame('exact', $this->text(TestDocuments::zip($others + $entries)));
		unset($entries['word/document.xml']);
		$this->assertSame('first', $this->text(TestDocuments::zip($entries + $others)));
	}

	public function testTheTypeComesFromTheContentAndNotTheName(): void {
		$this->assertSame('odt', $this->read(TestDocuments::odf('odt', '<text:p>x</text:p>'), 'really.xlsx')->toArray()['structuredContent']['type']);
	}

	public function testReadsAnElementWithTheMostAttributes(): void {
		$attributes = implode(' ', array_map(static fn (int $i): string => 'a' . $i . '=">"', range(1, 250)));

		$this->assertSame('x', $this->text(TestDocuments::docx('<w:p ' . $attributes . '><w:r><w:t>x</w:t></w:r></w:p>')));
	}

	public function testReadsADocumentWithoutText(): void {
		$this->assertSame(['parts' => 1, 'text' => ''], array_slice($this->read(TestDocuments::docx(''))->toArray()['structuredContent'], 3));
	}

	public function testPartsNeverSplitACharacterAndJoinToTheWholeText(): void {
		$text = str_repeat('aé€😀', 60_000);
		$bytes = TestDocuments::docx('<w:p><w:r><w:t>' . $text . '</w:t></w:r></w:p><w:p><w:r><w:t>end</w:t></w:r></w:p>');

		$joined = '';
		foreach ([1 => 100_000, 2 => 100_000, 3 => 40_004] as $part => $length) {
			$result = $this->read($bytes, part: $part)->toArray()['structuredContent'];
			$this->assertSame([$part, 3], [$result['part'], $result['parts']]);
			$this->assertSame($length, mb_strlen($result['text'], 'UTF-8'));
			$this->assertTrue(mb_check_encoding($result['text'], 'UTF-8'));
			$joined .= $result['text'];
		}
		$this->assertSame($text . "\nend", $joined);
		$this->assertError('There is no part 4. The document has 3: /a.docx', $this->read($bytes, part: 4));
	}

	/** @return array<string, array{mixed}> */
	public static function badParts(): array {
		return ['zero' => [0], 'over the most' => [101], 'text' => ['1'], 'fraction' => [1.5]];
	}

	#[DataProvider('badParts')]
	public function testRefusesABadPart(mixed $part): void {
		$this->expectException(InvalidToolArgumentException::class);
		$this->expectExceptionMessage('part must be an integer from 1 to 100');
		$this->read(TestDocuments::docx(''), part: $part);
	}

	/** @return array<string, array{\Closure(): string, string}> */
	public static function refused(): array {
		$docx = static fn (string $main): string => TestDocuments::zip(TestDocuments::ooxml('docx', $main));
		$old = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 2000);
		$notOffice = 'Not a DOCX, XLSX, PPTX, ODT, ODS or ODP document';
		$encrypted = 'The document is protected with a password';
		$damaged = 'The document is damaged';
		$docType = 'The document has a DOCTYPE, which this tool refuses';
		$tooManyAttributes = 'The document has more than 250 attributes on an element, the most this tool reads';
		$tooMuch = 'The document has more than 10000000 characters of text, the most this tool reads';
		$cells = static fn (string $cell): string => TestDocuments::odf('ods', '<table:table table:name="S"><table:table-row>' . $cell . '</table:table-row></table:table>');
		return [
			'empty file' => [static fn (): string => '', $notOffice],
			'plain text' => [static fn (): string => 'hello', $notOffice],
			'PDF' => [static fn (): string => "%PDF-1.7\n", $notOffice],
			'another ZIP' => [static fn (): string => TestDocuments::zip(['a.txt' => 'hello']), $notOffice],
			'another OpenDocument type' => [static fn (): string => TestDocuments::zip(['mimetype' => 'application/vnd.oasis.opendocument.graphics', 'content.xml' => '<a/>']), $notOffice],
			'macro-enabled' => [static fn (): string => TestDocuments::zip(['[Content_Types].xml' => '<Types><Override PartName="/word/document.xml" ContentType="application/vnd.ms-word.document.macroEnabled.main+xml"/></Types>'] + TestDocuments::ooxml('docx', '<a/>')), $notOffice],
			'old binary format' => [static fn (): string => $old, 'An old binary Office format (such as .doc, .xls or .ppt), which this tool cannot read. Save it as DOCX, XLSX or PPTX first'],
			'OOXML with a password' => [static fn (): string => $old . mb_convert_encoding('EncryptedPackage', 'UTF-16LE'), $encrypted],
			'OpenDocument with a password' => [static fn (): string => TestDocuments::odf('odt', '', ['META-INF/manifest.xml' => '<manifest:manifest><manifest:encryption-data/></manifest:manifest>']), $encrypted],
			'OpenDocument in one encrypted entry' => [static fn (): string => TestDocuments::odf('odt', '', ['encrypted-package' => 'x']), $encrypted],
			'ZIP cut short' => [static fn (): string => substr(TestDocuments::docx('<w:p/>'), 0, -40), $damaged],
			'missing main part' => [static fn (): string => TestDocuments::zip(array_diff_key(TestDocuments::ooxml('docx', ''), ['word/document.xml' => ''])), $damaged],
			'malformed XML' => [static fn (): string => $docx('<w:document xmlns:w="urn:w"><w:body><w:p></w:body></w:document>'), $damaged],
			'XML cut short' => [static fn (): string => $docx('<w:document xmlns:w="urn:w"><w:body>'), $damaged],
			'empty XML' => [static fn (): string => $docx(''), $damaged],
			'wrong bytes in an entry' => [static function (): string {
				// Stored, not deflated, so the XML stays well formed.
				$bytes = TestDocuments::odf('odt', '<text:p>x</text:p>');
				return str_replace('opendocument.text', 'opendocument.tExt', $bytes);
			}, $damaged],
			'external entity' => [static fn (): string => $docx('<!DOCTYPE d [<!ENTITY x SYSTEM "file:///etc/passwd">]><d><p><t>&x;</t></p></d>'), $docType],
			'external DTD' => [static fn (): string => $docx('<!DOCTYPE d SYSTEM "http://127.0.0.1:9/x.dtd"><d/>'), $docType],
			'entities that grow' => [static fn (): string => $docx('<!DOCTYPE d [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;">]><d><p><t>&b;</t></p></d>'), $docType],
			'DOCTYPE behind a long comment' => [static fn (): string => $docx('<!--' . bin2hex(random_bytes(20_000)) . '<a "--><!DOCTYPE d><d/>'), $docType],
			'an element with many attributes' => [static fn (): string => $docx('<d><p ' . implode(' ', array_map(static fn (int $i): string => 'a' . $i . '=">"', range(1, 40_000))) . '/></d>'), $tooManyAttributes],
			'just too many attributes' => [static fn (): string => $docx('<d ' . implode(' ', array_map(static fn (int $i): string => 'a' . $i . "=''", range(1, 251))) . '/>'), $tooManyAttributes],
			'many open namespaces, in a part left out' => [static fn (): string => $docx('<d><del>' . implode('', array_map(static fn (int $i): string => '<a xmlns:a' . $i . '="u" xmlns:b' . $i . '="u" xmlns:c' . $i . '="u" xmlns:d' . $i . '="u" xmlns:e' . $i . '="u" xmlns:f' . $i . '="u">', range(1, 180))) . str_repeat('</a>', 180) . '</del></d>'), 'The document has more than 1000 attributes on nested elements, the most this tool reads'],
			'too many comments, in a part left out' => [static fn (): string => $docx('<d><del>' . str_repeat('<?a?>', 3_000_000) . '</del></d>'), 'The document has more than 3000000 XML nodes, the most this tool reads'],
			'large manifest' => [static fn (): string => TestDocuments::odf('odt', '', ['META-INF/manifest.xml' => str_repeat(' ', 5_000_000)]), 'The document has more than 4194304 bytes in META-INF/manifest.xml, the most this tool reads'],
			'XML in UTF-16' => [static fn (): string => $docx("\xFF\xFE" . mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><d/>', 'UTF-16LE')), $damaged],
			'deep nesting' => [static fn (): string => $docx(str_repeat('<a>', 202) . str_repeat('</a>', 202)), 'The document has more than 200 levels of nested elements, the most this tool reads'],
			'too many entries' => [static fn (): string => TestDocuments::zip(TestDocuments::ooxml('docx', '<a/>') + array_fill_keys(array_map(static fn (int $i): string => 'e' . $i, range(1, 9_997)), '')), 'The document has more than 10000 ZIP entries, the most this tool reads'],
			'too many nodes, over all sheets' => [static fn (): string => TestDocuments::xlsx(array_fill_keys(['A', 'B', 'C', 'D'], '<row>' . str_repeat('<c/>', 750_000) . '</row>')), 'The document has more than 3000000 XML nodes, the most this tool reads'],
			'a cell in a million columns' => [static fn (): string => $cells('<table:table-cell table:number-columns-repeated="1000000"><text:p>x</text:p></table:table-cell>'), 'The document has more than 16384 columns in a table, the most this tool reads'],
			'a long cell in every column' => [static fn (): string => $cells('<table:table-cell table:number-columns-repeated="16384"><text:p>' . str_repeat('x', 5000) . '</text:p></table:table-cell>'), $tooMuch],
			'a long text in one cell' => [static fn (): string => $cells('<table:table-cell>' . str_repeat('<text:p>' . str_repeat('x', 1_000_000) . '</text:p>', 60) . '</table:table-cell>'), $tooMuch],
			'a row ten million times' => [static fn (): string => TestDocuments::odf('ods', '<table:table table:name="S"><table:table-row table:number-rows-repeated="99999999999999999999"><table:table-cell><text:p>x</text:p></table:table-cell></table:table-row></table:table>'), 'The document has more than 1048576 rows in a table, the most this tool reads'],
			'a long row a million times' => [static fn (): string => TestDocuments::odf('ods', '<table:table table:name="S"><table:table-row table:number-rows-repeated="1000000"><table:table-cell><text:p>xxxxxxxxxxxxxxxx</text:p></table:table-cell></table:table-row></table:table>'), $tooMuch],
			'a shared string many times' => [static fn (): string => TestDocuments::xlsx(['S' => str_repeat('<row><c t="s"><v>0</v></c></row>', 1100)], '<si><t>' . str_repeat('x', 10_000) . '</t></si>'), $tooMuch],
		];
	}

	/**
	 * @param \Closure(): string $document
	 */
	#[DataProvider('refused')]
	public function testRefusesWithAClearError(\Closure $document, string $expected): void {
		$bytes = $document();
		memory_reset_peak_usage();
		$before = memory_get_usage();

		// failOnWarning makes a PHP warning fail this test too.
		$this->assertError($expected . ': /a.docx', $this->read($bytes));
		$this->assertLessThan(32 * 1024 * 1024, memory_get_peak_usage() - $before);
	}

	/** @return array<string, array{bool}> */
	public static function sizes(): array {
		return ['true size' => [false], 'false size' => [true]];
	}

	#[DataProvider('sizes')]
	public function testStopsAZipBombWhateverSizeItDeclares(bool $false): void {
		$size = Package::MAX_UNPACKED_BYTES + 1000;
		$bytes = TestDocuments::zip(TestDocuments::ooxml('docx', '<a>' . str_repeat(' ', $size - 7) . '</a>'));
		if ($false) {
			$bytes = str_replace(pack('V', $size), pack('V', 100), $bytes, $count);
			$this->assertSame(2, $count, 'the size is in the entry and in the directory');
		}
		$this->assertLessThan(200_000, strlen($bytes));
		memory_reset_peak_usage();
		$before = memory_get_usage();

		$this->assertError('The document has more than 104857600 unpacked bytes, the most this tool reads: /a.docx', $this->read($bytes));
		$this->assertLessThan(4 * 1024 * 1024, memory_get_peak_usage() - $before);
	}

	public function testManyErrorsInTheXmlDoNotFillMemory(): void {
		// A prefix without a namespace is an error libxml recovers from.
		$bytes = TestDocuments::docx(str_repeat('<q:b/>', 200_000));
		$previous = libxml_use_internal_errors(true);
		try {
			$this->assertFalse($this->read($bytes)->isError());
			$this->assertTrue(libxml_use_internal_errors(true), 'the setting is put back');
			$this->assertSame([], libxml_get_errors());
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
	}

	public function testReadsWhenExternalEntityLoadingIsOff(): void {
		// Nextcloud sets this loader for every request.
		libxml_set_external_entity_loader(static fn () => null);
		try {
			$this->assertSame('x', $this->text(TestDocuments::docx('<w:p><w:r><w:t>x</w:t></w:r></w:p>')));
		} finally {
			libxml_set_external_entity_loader(null);
		}
	}

	public function testRefusesAShareWhoseContentTheUserMayNotSee(): void {
		$share = $this->createMock(IShare::class);
		$share->method('canSeeContent')->willReturn(false);
		$storage = $this->createMock(ISharedStorage::class);
		$storage->method('instanceOfStorage')->willReturn(true);
		$storage->method('getShare')->willReturn($share);
		$file = $this->createMock(File::class);
		$file->method('getStorage')->willReturn($storage);
		$file->expects($this->never())->method('fopen');

		$this->expectException(NotPermittedException::class);
		$this->readFile($file);
	}

	public function testRefusesAFolder(): void {
		$this->assertError('Not a file: /a.docx', $this->readFile($this->createMock(Folder::class)));
	}

	public function testStopsAtTheFileLimitWhateverTheCachedSize(): void {
		UnsizedStream::register();
		UnsizedStream::$served = 0;
		$file = $this->file(static fn () => fopen('chorus-unsized://' . DocumentReader::MAX_FILE_BYTES * 2, 'rb'));
		$file->method('getSize')->willReturn(10);

		$this->assertError('The document has more than 20971520 bytes, the most this tool reads: /a.docx', $this->readFile($file));
		$this->assertLessThan(DocumentReader::MAX_FILE_BYTES + 100_000, UnsizedStream::$served);
	}

	public function testLeavesNoTemporaryFileWhenTheFileDoesNotOpen(): void {
		$this->expectException(GenericFileException::class);
		$this->readFile($this->file(static fn () => false));
	}

	private function assertError(string $expected, ToolResult $result): void {
		$this->assertSame(['content' => [['type' => 'text', 'text' => $expected]], 'isError' => true], $result->toArray());
	}

	private function text(string $bytes): string {
		$result = $this->read($bytes)->toArray();
		$this->assertArrayHasKey('structuredContent', $result, $result['content'][0]['text']);
		return $result['structuredContent']['text'];
	}

	private function read(string $bytes, string $path = 'a.docx', mixed $part = null): ToolResult {
		return $this->readFile($this->file(static function () use ($bytes) {
			$handle = fopen('php://memory', 'r+b');
			fwrite($handle, $bytes);
			rewind($handle);
			return $handle;
		}), $path, $part);
	}

	/**
	 * @param \Closure(): (resource|false) $open
	 */
	private function file(\Closure $open): File&\PHPUnit\Framework\MockObject\MockObject {
		$storage = $this->createMock(IStorage::class);
		$storage->method('instanceOfStorage')->willReturn(false);
		$file = $this->createMock(File::class);
		$file->method('getStorage')->willReturn($storage);
		$file->method('fopen')->with('rb')->willReturnCallback($open);
		return $file;
	}

	private function readFile(\OCP\Files\Node $node, string $path = 'a.docx', mixed $part = null): ToolResult {
		$home = $this->createMock(Folder::class);
		$home->method('get')->with($path)->willReturn($node);
		$tempManager = $this->createMock(ITempManager::class);
		$tempManager->method('getTemporaryFile')->willReturnCallback(function (): string {
			return $this->temporary[] = (string)tempnam(sys_get_temp_dir(), 'chorus-test');
		});
		return (new DocumentReader($tempManager))->read($home, $path, $part === null ? [] : ['part' => $part]);
	}
}
