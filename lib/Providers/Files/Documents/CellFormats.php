<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * Which cells of an XLSX workbook hold a date or a time, and how to write it. XLSX stores both as
 * a number of days; only the cell's number format says so.
 */
final class CellFormats {
	/** More cell formats than Excel allows (65,490). Later ones count as plain numbers. */
	private const MAX_FORMATS = 65_536;
	private const DATE = 1;
	private const TIME = 2;
	/** A length of time, such as 26:30:00. */
	private const ELAPSED = 3;
	/** The day before 10000-01-01. */
	private const LAST_DAY = 2_958_465;

	/** @var array<int, int> the kind of each cell format that is a date or a time */
	private array $kinds = [];

	public function __construct(
		/** The workbook counts days from 1904, as old Mac files do, not from 1900. */
		private readonly bool $from1904,
	) {
	}

	/**
	 * @throws DocumentException
	 */
	public function read(XmlCursor $xml): void {
		$custom = [];
		$inFormats = $inCells = false;
		$index = 0;
		while ($xml->read()) {
			if ($xml->event !== XmlCursor::START && $xml->event !== XmlCursor::END) {
				continue;
			}
			if ($xml->name === 'numFmts') {
				$inFormats = $xml->event === XmlCursor::START;
			} elseif ($xml->name === 'cellXfs') {
				$inCells = $xml->event === XmlCursor::START;
			} elseif ($xml->event !== XmlCursor::START) {
				continue;
			} elseif ($inFormats && $xml->name === 'numFmt' && count($custom) < self::MAX_FORMATS) {
				$custom[(int)$xml->attribute('numFmtId')] = self::kindOfCode((string)$xml->attribute('formatCode'));
			} elseif ($inCells && $xml->name === 'xf' && $index < self::MAX_FORMATS) {
				$format = (int)$xml->attribute('numFmtId');
				$kind = $custom[$format] ?? self::kindOfBuiltIn($format);
				if ($kind !== 0) {
					$this->kinds[$index] = $kind;
				}
				$index++;
			}
		}
	}

	/**
	 * A stored number as a date or a time when the cell's format is one, else unchanged.
	 */
	public function format(string $value, int $format): string {
		$kind = $this->kinds[$format] ?? 0;
		if ($kind === 0 || !is_numeric($value)) {
			return $value;
		}
		$days = (float)$value;
		if ($days < 0 || $days >= self::LAST_DAY + 1) {
			return $value;
		}
		$seconds = (int)round($days * 86400);
		if ($kind === self::ELAPSED) {
			return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
		}
		$day = intdiv($seconds, 86400);
		$time = gmdate('H:i:s', $seconds % 86400);
		if ($day === 0 && !$this->from1904) {
			return $kind === self::TIME ? $time : $value;
		}
		if ($day === 0 && $kind === self::TIME) {
			return $time;
		}
		return $this->date($day) . ($seconds % 86400 === 0 ? '' : ' ' . $time);
	}

	private function date(int $day): string {
		if ($this->from1904) {
			return gmdate('Y-m-d', gmmktime(0, 0, 0, 1, 1 + $day, 1904));
		}
		// Excel counts 29 February 1900, a day that never was.
		if ($day === 60) {
			return '1900-02-29';
		}
		return gmdate('Y-m-d', gmmktime(0, 0, 0, 1, $day < 60 ? $day : $day - 1, 1900));
	}

	private static function kindOfCode(string $code): int {
		// The first section is for positive numbers.
		$code = strtolower((string)preg_replace('/"[^"]*"?|\\\\.|[_*]./su', '', $code));
		$code = explode(';', $code)[0];
		if (preg_match('/\[(h+|m+|s+)\]/', $code) === 1) {
			return self::ELAPSED;
		}
		$code = str_replace('general', '', (string)preg_replace('/\[[^\]]*\]/', '', $code));
		if (preg_match('/[yd]/', $code) === 1) {
			return self::DATE;
		}
		if (preg_match('/[hs]/', $code) === 1) {
			return self::TIME;
		}
		return str_contains($code, 'm') ? self::DATE : 0;
	}

	/**
	 * The formats every workbook has without listing them, with the East Asian ones (27-36, 50-58).
	 */
	private static function kindOfBuiltIn(int $format): int {
		return match (true) {
			$format >= 14 && $format <= 17, $format === 22, $format >= 27 && $format <= 36, $format >= 50 && $format <= 58 => self::DATE,
			$format >= 18 && $format <= 21, $format === 45, $format === 47 => self::TIME,
			$format === 46 => self::ELAPSED,
			default => 0,
		};
	}
}
