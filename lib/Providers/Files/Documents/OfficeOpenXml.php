<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * The OOXML formats: DOCX, XLSX and PPTX. The type comes from the content type of the main part.
 */
final class OfficeOpenXml {
	private const TYPES = [
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml' => 'docx',
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml' => 'xlsx',
		'application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml' => 'pptx',
	];
	/**
	 * Elements whose text is not part of the document as it reads: properties, deleted and moved
	 * text, the reading aid above East Asian text, Fallback, a second copy of a drawing, and what
	 * newer Office versions add for themselves.
	 */
	private const SKIP = [
		'pPr' => true, 'rPr' => true, 'sectPr' => true, 'sdtPr' => true, 'tblPr' => true, 'trPr' => true, 'tcPr' => true,
		'del' => true, 'moveFrom' => true, 'rt' => true, 'Fallback' => true, 'extLst' => true,
	];
	/** The placeholders that hold a slide's footer. */
	private const FOOTERS = ['hdr' => true, 'ftr' => true, 'dt' => true, 'sldNum' => true];

	/**
	 * @return string the type, such as "docx"
	 * @throws DocumentException
	 */
	public static function read(Package $package, TextParts $out): string {
		$main = null;
		foreach ($package->relationships('') as $relationship) {
			if ($relationship['type'] === 'officeDocument') {
				$main = $relationship['target'];
			}
		}
		$type = $main === null ? null : self::TYPES[self::contentType($package, $main)] ?? null;
		if ($main === null || $type === null) {
			throw DocumentException::unsupported();
		}
		match ($type) {
			'docx' => self::body($package->xml($main), new FlowText($out)),
			'xlsx' => Workbook::read($package, $main, $out),
			'pptx' => self::slides($package, $main, new FlowText($out)),
		};
		return $type;
	}

	/**
	 * The content type of a part: its own, or the default for its extension.
	 */
	private static function contentType(Package $package, string $part): string {
		$default = '';
		$xml = $package->xml('[Content_Types].xml');
		while ($xml->read()) {
			if ($xml->event !== XmlCursor::START) {
				continue;
			}
			if ($xml->name === 'Override' && strcasecmp(ltrim((string)$xml->attribute('PartName'), '/'), $part) === 0) {
				return (string)$xml->attribute('ContentType');
			}
			if ($xml->name === 'Default' && strcasecmp((string)$xml->attribute('Extension'), pathinfo($part, PATHINFO_EXTENSION)) === 0) {
				$default = (string)$xml->attribute('ContentType');
			}
		}
		return $default;
	}

	private static function slides(Package $package, string $main, FlowText $flow): void {
		$relationships = $package->relationships($main);
		$slides = [];
		$xml = $package->xml($main);
		while ($xml->read()) {
			if ($xml->event === XmlCursor::START && $xml->name === 'extLst') {
				// Holds the sections, which list the slides again.
				$xml->skip();
			} elseif ($xml->event === XmlCursor::START && $xml->name === 'sldId') {
				if (count($slides) >= Package::MAX_ENTRIES) {
					throw DocumentException::limit('slides', Package::MAX_ENTRIES);
				}
				$slides[] = $relationships[$xml->relationshipId()]['target'] ?? throw DocumentException::damaged();
			}
		}
		foreach ($slides as $i => $slide) {
			$flow->heading('Slide ' . ($i + 1));
			self::body($package->xml($slide), $flow);
		}
	}

	/**
	 * Paragraphs and tables. WordprocessingML and DrawingML, which slides use, name them alike.
	 */
	private static function body(XmlCursor $xml, FlowText $flow): void {
		$inText = $inFooter = false;
		while ($xml->read()) {
			if ($xml->event === XmlCursor::TEXT) {
				if ($inText) {
					$flow->text($xml->text());
				}
			} elseif ($xml->event === XmlCursor::START) {
				if (isset(self::SKIP[$xml->name]) || ($inFooter && $xml->name === 'txBody')) {
					$xml->skip();
					continue;
				}
				match ($xml->name) {
					't' => $inText = true,
					'p' => $flow->startParagraph(),
					'tbl' => $flow->startTable(),
					'tc' => $flow->startCell(),
					'tab', 'ptab' => $flow->tab(),
					'br', 'cr' => $flow->lineBreak(),
					'noBreakHyphen' => $flow->text('-'),
					'ph' => $inFooter = isset(self::FOOTERS[$xml->attribute('type') ?? '']),
					default => null,
				};
			} elseif ($xml->event === XmlCursor::END) {
				match ($xml->name) {
					't' => $inText = false,
					'p' => $flow->endParagraph(),
					'tr' => $flow->endRow(),
					'tc' => $flow->endCell(),
					'sp' => $inFooter = false,
					default => null,
				};
			}
		}
	}
}
