<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Providers\Files\Documents;

/**
 * Builds small Office documents for the tests, so the repository holds no document files.
 */
final class TestDocuments {
	private const OFFICE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	private const MAIN = [
		'docx' => ['word/document.xml', 'wordprocessingml.document'],
		'xlsx' => ['xl/workbook.xml', 'spreadsheetml.sheet'],
		'pptx' => ['ppt/presentation.xml', 'presentationml.presentation'],
	];
	private const ODF = [
		'odt' => 'text',
		'ods' => 'spreadsheet',
		'odp' => 'presentation',
	];

	/**
	 * @param array<string, string> $entries content by entry name
	 */
	public static function zip(array $entries): string {
		$file = (string)tempnam(sys_get_temp_dir(), 'chorus-test');
		$zip = new \ZipArchive();
		$zip->open($file, \ZipArchive::OVERWRITE);
		foreach ($entries as $name => $content) {
			$zip->addFromString($name, $content);
		}
		$zip->close();
		$bytes = (string)file_get_contents($file);
		unlink($file);
		return $bytes;
	}

	/**
	 * @param string $body what w:body holds
	 */
	public static function docx(string $body): string {
		return self::zip(self::ooxml('docx', '<w:document xmlns:w="urn:w" xmlns:mc="urn:mc" xmlns:wps="urn:wps"><w:body>' . $body . '</w:body></w:document>'));
	}

	/**
	 * @param array<string, string> $sheets what sheetData holds, by sheet name
	 * @param string $strings the si elements
	 * @param string $styles what styleSheet holds
	 */
	public static function xlsx(array $sheets, string $strings = '', string $styles = '', string $properties = ''): string {
		$list = '';
		$relationships = self::relationship('strings', 'sharedStrings', 'sharedStrings.xml') . self::relationship('styles', 'styles', '/xl/styles.xml');
		$entries = [];
		foreach (array_keys($sheets) as $i => $name) {
			$list .= '<sheet name="' . $name . '" sheetId="' . ($i + 1) . '" r:id="s' . $i . '"/>';
			$relationships .= self::relationship('s' . $i, 'worksheet', 'worksheets/sheet' . $i . '.xml');
			$entries['xl/worksheets/sheet' . $i . '.xml'] = '<worksheet><sheetData>' . $sheets[$name] . '</sheetData><conditionalFormatting><formula>1</formula></conditionalFormatting></worksheet>';
		}
		return self::zip(self::ooxml('xlsx', '<workbook xmlns:r="' . self::OFFICE . '">' . $properties . '<sheets>' . $list . '</sheets></workbook>', $relationships) + $entries + [
			'xl/sharedStrings.xml' => '<sst>' . $strings . '</sst>',
			'xl/styles.xml' => '<styleSheet>' . $styles . '</styleSheet>',
		]);
	}

	/**
	 * @param array<int, string> $slides what each slide holds, by the number in its file name, in
	 *                                   the presentation's order
	 */
	public static function pptx(array $slides): string {
		$list = $relationships = '';
		$entries = [];
		foreach ($slides as $number => $slide) {
			$list .= '<p:sldId id="' . (256 + $number) . '" r:id="s' . $number . '"/>';
			$relationships .= self::relationship('s' . $number, 'slide', 'slides/slide' . $number . '.xml');
			$entries['ppt/slides/slide' . $number . '.xml'] = '<p:sld xmlns:p="urn:p" xmlns:a="urn:a">' . $slide . '</p:sld>';
		}
		return self::zip(self::ooxml('pptx', '<p:presentation xmlns:p="urn:p" xmlns:r="' . self::OFFICE . '"><p:sldIdLst>' . $list . '</p:sldIdLst><p:extLst><p:ext><p14:sectionLst xmlns:p14="urn:p14"><p14:sldIdLst><p14:sldId id="256"/></p14:sldIdLst></p14:sectionLst></p:ext></p:extLst></p:presentation>', $relationships) + $entries);
	}

	/**
	 * @param string $type odt, ods or odp
	 * @param string $body what office:text, office:spreadsheet or office:presentation holds
	 * @param array<string, string> $extra more entries
	 */
	public static function odf(string $type, string $body, array $extra = []): string {
		$kind = self::ODF[$type];
		$namespaces = '';
		foreach (['office', 'text', 'table', 'drawing', 'presentation'] as $prefix) {
			$namespaces .= ' xmlns:' . $prefix . '="urn:oasis:names:tc:opendocument:xmlns:' . $prefix . ':1.0"';
		}
		return self::zip([
			'mimetype' => 'application/vnd.oasis.opendocument.' . $kind,
			'content.xml' => '<office:document-content' . $namespaces . ' xmlns:svg="urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0"><office:body><office:' . $kind . '>'
				. $body . '</office:' . $kind . '></office:body></office:document-content>',
		] + $extra);
	}

	/**
	 * The entries of an OOXML document: its main part and what leads to it.
	 *
	 * @return array<string, string>
	 */
	public static function ooxml(string $type, string $main, string $relationships = ''): array {
		[$part, $contentType] = self::MAIN[$type];
		return [
			'[Content_Types].xml' => '<Types><Default Extension="xml" ContentType="application/xml"/><Override PartName="/' . $part
				. '" ContentType="application/vnd.openxmlformats-officedocument.' . $contentType . '.main+xml"/></Types>',
			'_rels/.rels' => '<Relationships>' . self::relationship('main', 'officeDocument', $part) . '</Relationships>',
			$part => $main,
			dirname($part) . '/_rels/' . basename($part) . '.rels' => '<Relationships>' . $relationships . '</Relationships>',
		];
	}

	private static function relationship(string $id, string $type, string $target): string {
		return '<Relationship Id="' . $id . '" Type="' . self::OFFICE . '/' . $type . '" Target="' . $target . '"/>';
	}
}
