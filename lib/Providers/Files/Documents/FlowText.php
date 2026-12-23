<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * Lays out paragraphs and tables: one line for a paragraph, one line for a table row with a tab
 * between its cells. Inside a cell, breaks and tables become spaces, so a row stays on one line.
 */
final class FlowText {
	private TableRows $rows;
	/** Open cells, with those of tables inside a cell. */
	private int $cells = 0;
	private int $column = 0;
	private string $cell = '';
	private int $cellChars = 0;
	/** The line, or the cell, has text. */
	private bool $hasText = false;
	/** The cell needs a space before more text. */
	private bool $space = false;

	public function __construct(
		private readonly TextParts $out,
	) {
		$this->rows = new TableRows($out);
	}

	/** A line of its own, such as "Slide 2", after an empty line. */
	public function heading(string $text): void {
		$this->out->newline();
		$this->out->newline();
		$this->out->add(TextParts::inline($text));
		$this->out->newline();
		$this->hasText = false;
	}

	/**
	 * @throws DocumentException
	 */
	public function text(string $text): void {
		$text = TextParts::inline($text);
		if ($text === '') {
			return;
		}
		if ($this->cells > 0) {
			$text = $this->space ? ' ' . $text : $text;
			$this->space = false;
			$this->cellChars += mb_strlen($text, 'UTF-8');
			if ($this->cellChars > $this->out->remaining()) {
				throw TextParts::tooMuch();
			}
			$this->cell .= $text;
		} else {
			$this->out->add($text);
		}
		$this->hasText = true;
	}

	public function tab(): void {
		if ($this->cells > 0) {
			$this->space = $this->hasText;
		} else {
			$this->out->add("\t");
			$this->hasText = true;
		}
	}

	public function lineBreak(): void {
		if ($this->cells > 0) {
			$this->space = $this->hasText;
		} else {
			$this->out->newline();
			$this->hasText = false;
		}
	}

	/** A paragraph inside another one, such as a text box, starts on its own line. */
	public function startParagraph(): void {
		if ($this->hasText) {
			$this->lineBreak();
		}
	}

	public function endParagraph(): void {
		$this->lineBreak();
	}

	public function startTable(): void {
		if ($this->cells === 0) {
			$this->startParagraph();
			$this->rows = new TableRows($this->out);
		}
	}

	public function startCell(): void {
		if ($this->cells++ > 0) {
			$this->space = $this->hasText;
			return;
		}
		$this->cell = '';
		$this->cellChars = 0;
		$this->hasText = $this->space = false;
	}

	/**
	 * @param int $times how many equal cells this one stands for. Not followed in a table inside a cell.
	 * @param string $fallback for a cell without text
	 * @throws DocumentException
	 */
	public function endCell(int $times = 1, string $fallback = ''): void {
		if (--$this->cells > 0) {
			$this->space = $this->hasText;
			return;
		}
		$this->rows->cell($this->column, $this->cell === '' ? $fallback : $this->cell, $times);
		$this->column += $times;
		$this->hasText = $this->space = false;
	}

	/**
	 * @param int $times how many equal rows this one stands for. Not followed in a table inside a cell.
	 * @throws DocumentException
	 */
	public function endRow(int $times = 1): void {
		if ($this->cells > 0) {
			$this->lineBreak();
			return;
		}
		$this->rows->endRow($times);
		$this->column = 0;
	}
}
