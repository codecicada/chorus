<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * The sheets of an XLSX workbook, in the workbook's order. A cell shows its stored value: for a
 * formula, the result the last program to save it stored.
 */
final class Workbook {
	/**
	 * @param string $main the workbook part
	 * @throws DocumentException
	 */
	public static function read(Package $package, string $main, TextParts $out): void {
		$relationships = $package->relationships($main);
		[$sheets, $from1904] = self::sheets($package->xml($main));
		$formats = new CellFormats($from1904);
		$strings = new SharedStrings();
		foreach ($relationships as $relationship) {
			if ($relationship['type'] === 'styles') {
				$formats->read($package->xml($relationship['target']));
			} elseif ($relationship['type'] === 'sharedStrings') {
				$strings = SharedStrings::read($package->xml($relationship['target']));
			}
		}
		$flow = new FlowText($out);
		foreach ($sheets as [$name, $id]) {
			$relationship = $relationships[$id] ?? throw DocumentException::damaged();
			// Chart sheets have no cells.
			if ($relationship['type'] === 'worksheet') {
				$flow->heading('Sheet: ' . $name);
				self::sheet($package->xml($relationship['target']), $strings, $formats, new TableRows($out));
			}
		}
	}

	/**
	 * @return array{list<array{string, string}>, bool} each sheet's name and relationship id, and
	 *                                                  whether days count from 1904
	 */
	private static function sheets(XmlCursor $xml): array {
		$sheets = [];
		$from1904 = false;
		while ($xml->read()) {
			if ($xml->event !== XmlCursor::START) {
				continue;
			}
			if ($xml->name === 'extLst') {
				// Newer Excel versions repeat some of these names in here, with other content.
				$xml->skip();
			} elseif ($xml->name === 'workbookPr') {
				$from1904 = in_array($xml->attribute('date1904'), ['1', 'true'], true);
			} elseif ($xml->name === 'sheet') {
				if (count($sheets) >= Package::MAX_ENTRIES) {
					throw DocumentException::limit('sheets', Package::MAX_ENTRIES);
				}
				$sheets[] = [(string)$xml->attribute('name'), $xml->relationshipId()];
			}
		}
		return [$sheets, $from1904];
	}

	private static function sheet(XmlCursor $xml, SharedStrings $strings, CellFormats $formats, TableRows $rows): void {
		$lastRow = $column = $format = 0;
		$type = $value = $formula = '';
		$inCell = false;
		$field = '';
		while ($xml->read()) {
			if ($xml->event === XmlCursor::TEXT) {
				if ($field === 'f') {
					$formula .= $xml->text();
				} elseif ($field !== '') {
					$value .= $xml->text();
				}
				if (strlen($value) + strlen($formula) > TextParts::MAX_BYTES) {
					throw TextParts::tooMuch();
				}
			} elseif ($xml->event === XmlCursor::START) {
				switch ($xml->name) {
					case 'row':
						$row = (int)($xml->attribute('r') ?? $lastRow + 1);
						if ($row > $lastRow + 1) {
							// The sheet leaves out the empty rows before this one.
							$rows->endRow();
						}
						$lastRow = $row;
						$column = -1;
						break;
					case 'c':
						$inCell = true;
						$column = self::column($xml->attribute('r')) ?? $column + 1;
						$type = $xml->attribute('t') ?? 'n';
						$format = (int)$xml->attribute('s');
						$value = $formula = '';
						break;
					case 'rPh':
						$xml->skip();
						break;
					case 'v':
					case 't':
					case 'f':
						$field = $inCell ? $xml->name : '';
				}
			} elseif ($xml->event === XmlCursor::END) {
				switch ($xml->name) {
					case 'row':
						$rows->endRow();
						break;
					case 'c':
						$inCell = false;
						$rows->cell($column, self::value($type, $value, $formula, $format, $strings, $formats));
						break;
					case 'v':
					case 't':
					case 'f':
						$field = '';
						break;
					case 'sheetData':
						// What follows is layout, validation rules and links.
						return;
				}
			}
		}
	}

	private static function value(string $type, string $value, string $formula, int $format, SharedStrings $strings, CellFormats $formats): string {
		if ($value === '') {
			// Some writers store a formula and leave the result to the next program that opens it. A
			// result that is an empty text has the type "str".
			return $formula === '' || $type === 'str' ? '' : '=' . $formula;
		}
		return match ($type) {
			's' => $strings->get((int)$value),
			'b' => trim($value) === '1' ? 'TRUE' : 'FALSE',
			'n' => $formats->format($value, $format),
			default => $value,
		};
	}

	/** The column of a cell reference such as "AB12", from 0. Null without a usable one. */
	private static function column(?string $reference): ?int {
		if ($reference === null || preg_match('/^[A-Z]{1,3}(?=\d)/', $reference, $match) !== 1) {
			return null;
		}
		$column = 0;
		foreach (str_split($match[0]) as $letter) {
			$column = $column * 26 + ord($letter) - 64;
		}
		return $column - 1;
	}
}
