<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * Lays out a table or a sheet: one line for a row, with a tab between its cells. Empty cells before a filled
 * one keep their tab, so a column stays in place. Empty rows in a row become one empty line.
 */
final class TableRows {
	/** The size of a sheet in Excel and in LibreOffice. */
	public const MAX_COLUMNS = 16_384;
	public const MAX_ROWS = 1_048_576;

	private string $row = '';
	private int $rowChars = 0;
	private int $tabs = 0;
	private int $columns = 0;
	private int $rows = 0;

	public function __construct(
		private readonly TextParts $out,
	) {
	}

	/**
	 * A cell, or the same cell in several columns. An empty one only moves on, whatever its count.
	 *
	 * @param int $column the first column, from 0; the next free one when it is already taken
	 * @throws DocumentException
	 */
	public function cell(int $column, string $text, int $times = 1): void {
		$text = trim(TextParts::inline($text), ' ');
		if ($text === '') {
			return;
		}
		$column = max($column, $this->columns);
		if ($times > self::MAX_COLUMNS - $column) {
			throw DocumentException::limit('columns in a table', self::MAX_COLUMNS);
		}
		$gap = $column - $this->tabs;
		// Before building the text: a few bytes can ask for a long text in every column.
		$this->rowChars += $gap + $times * (mb_strlen($text, 'UTF-8') + 1) - 1;
		if ($this->rowChars > $this->out->remaining()) {
			throw TextParts::tooMuch();
		}
		$this->row .= str_repeat("\t", $gap) . $text . str_repeat("\t" . $text, $times - 1);
		$this->tabs = $column + $times - 1;
		$this->columns = $column + $times;
	}

	/**
	 * Ends the row, or the same row several times. An empty one gives an empty line, whatever its count.
	 *
	 * @throws DocumentException
	 */
	public function endRow(int $times = 1): void {
		if ($this->row !== '') {
			if ($times > self::MAX_ROWS - $this->rows) {
				throw DocumentException::limit('rows in a table', self::MAX_ROWS);
			}
			$this->rows += $times;
			for ($i = 0; $i < $times; $i++) {
				$this->out->add($this->row);
				$this->out->newline();
			}
		} else {
			$this->out->newline();
		}
		$this->row = '';
		$this->rowChars = $this->tabs = $this->columns = 0;
	}
}
