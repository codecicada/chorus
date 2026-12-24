<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * The OpenDocument formats: ODT, ODS and ODP. The type comes from the "mimetype" entry, and all
 * the text is in content.xml. A sheet's cells hold the text as the last program showed it, dates and
 * formula results included.
 */
final class OpenDocument {
	private const TYPES = [
		'application/vnd.oasis.opendocument.text' => 'odt',
		'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
		'application/vnd.oasis.opendocument.presentation' => 'odp',
	];
	/**
	 * Elements whose text is not part of the document as it reads: deleted text, comments,
	 * footnotes, speaker notes, forms, scripts, the reading aid above East Asian text, and the
	 * description of a picture.
	 */
	private const SKIP = [
		'tracked-changes' => true, 'annotation' => true, 'note' => true, 'notes' => true, 'forms' => true,
		'script' => true, 'ruby-text' => true, 'desc' => true,
	];
	/** The classes of the frames that hold a slide's footer. */
	private const FOOTERS = ['header' => true, 'footer' => true, 'date-time' => true, 'page-number' => true];
	private const OFFICE = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';
	private const TABLE = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
	private const TEXT = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';
	private const DRAWING = 'urn:oasis:names:tc:opendocument:xmlns:drawing:1.0';
	private const PRESENTATION = 'urn:oasis:names:tc:opendocument:xmlns:presentation:1.0';
	private const SVG = 'urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0';
	/** The most spaces one text:s gives. */
	private const MAX_SPACES = 100;

	/**
	 * @return string the type, such as "odt"
	 * @throws DocumentException
	 */
	public static function read(Package $package, TextParts $out): string {
		$type = self::TYPES[trim($package->string('mimetype'))] ?? throw DocumentException::unsupported();
		// LibreOffice encrypts each entry and says so in the manifest, or puts the whole document
		// in one encrypted entry.
		if ($package->has('encrypted-package') || ($package->has('META-INF/manifest.xml') && str_contains($package->string('META-INF/manifest.xml'), 'encryption-data'))) {
			throw DocumentException::encrypted();
		}
		$xml = $package->xml('content.xml');
		$flow = new FlowText($out);
		while ($xml->read()) {
			if ($xml->event === XmlCursor::START && $xml->name === 'body') {
				self::body($xml, $flow, $type === 'ods');
			}
		}
		return $type;
	}

	private static function body(XmlCursor $xml, FlowText $flow, bool $sheets): void {
		$slide = $paragraphs = 0;
		$cellTimes = $rowTimes = 1;
		$stored = '';
		while ($xml->read()) {
			if ($xml->event === XmlCursor::TEXT) {
				if ($paragraphs > 0) {
					// A run of white space reads as one space; text:s stands for more.
					$flow->text((string)preg_replace('/[ \t\r\n]+/', ' ', $xml->text()));
				}
			} elseif ($xml->event === XmlCursor::START) {
				if (self::skips($xml, $sheets)) {
					$xml->skip();
					continue;
				}
				switch ($xml->name) {
					case 'page':
						$flow->heading('Slide ' . ++$slide);
						break;
					case 'p':
					case 'h':
						$paragraphs++;
						$flow->startParagraph();
						break;
					case 'table':
						if ($sheets) {
							$flow->heading('Sheet: ' . $xml->attribute('name', self::TABLE));
						}
						$flow->startTable();
						break;
					case 'table-row':
						$rowTimes = $xml->count('number-rows-repeated', self::TABLE);
						break;
					case 'table-cell':
					case 'covered-table-cell':
						$cellTimes = $xml->count('number-columns-repeated', self::TABLE);
						$stored = self::storedValue($xml);
						$flow->startCell();
						break;
					case 's':
						$flow->text(str_repeat(' ', min(self::MAX_SPACES, $xml->count('c', self::TEXT))));
						break;
					case 'tab':
						$flow->tab();
						break;
					case 'line-break':
						$flow->lineBreak();
				}
			} elseif ($xml->event === XmlCursor::END) {
				switch ($xml->name) {
					case 'p':
					case 'h':
						$paragraphs--;
						$flow->endParagraph();
						break;
					case 'table-row':
						$flow->endRow($rowTimes);
						$rowTimes = 1;
						break;
					case 'table-cell':
					case 'covered-table-cell':
						$flow->endCell($cellTimes, $stored);
						$cellTimes = 1;
						$stored = '';
						break;
					case 'body':
						return;
				}
			}
		}
	}

	private static function skips(XmlCursor $xml, bool $sheets): bool {
		if (isset(self::SKIP[$xml->name])) {
			return true;
		}
		return match ($xml->name) {
			// svg:title describes a picture; text:title shows the document's title.
			'title' => $xml->namespace() === self::SVG,
			'frame' => $sheets || isset(self::FOOTERS[$xml->attribute('class', self::PRESENTATION) ?? '']),
			// A drawing over a sheet is not the value of the cell it is anchored to.
			'shapes' => $sheets,
			'p', 's', 'span', 'table-cell', 'table-row' => false,
			default => $sheets && $xml->namespace() === self::DRAWING,
		};
	}

	/** The value of a cell, for one that has a value and no text. */
	private static function storedValue(XmlCursor $xml): string {
		return match ($xml->attribute('value-type', self::OFFICE)) {
			null => '',
			'string' => $xml->attribute('string-value', self::OFFICE) ?? '',
			'date' => $xml->attribute('date-value', self::OFFICE) ?? '',
			'time' => $xml->attribute('time-value', self::OFFICE) ?? '',
			'boolean' => $xml->attribute('boolean-value', self::OFFICE) ?? '',
			default => $xml->attribute('value', self::OFFICE) ?? '',
		};
	}
}
