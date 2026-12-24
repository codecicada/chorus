<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * Reads one XML file forward, one event at a time: the start of an element, its end, or text. An
 * empty element gives a start and an end too.
 *
 * It never loads an external entity, a DTD or anything from the network. MarkupGuard refuses a
 * DOCTYPE before. libxml's own limits stay on: 10 MB for one text, name or attribute.
 */
final class XmlCursor {
	/** Elements inside each other. Real documents stay far below it. */
	public const MAX_DEPTH = 200;
	/** Attributes and namespaces on an element and all those around it. */
	public const MAX_OPEN_ATTRIBUTES = 1000;

	public const START = 1;
	public const END = 2;
	public const TEXT = 3;
	/** Comments, processing instructions and the like. */
	public const OTHER = 0;

	/** What the cursor is on: START, END, TEXT or OTHER. */
	public int $event = self::OTHER;
	/** The element's name without its prefix, on START and END. */
	public string $name = '';
	/** Elements, comments and the like so far. */
	public int $nodes = 0;

	private readonly \XMLReader $reader;
	private bool $emptyElement = false;
	private bool $done = false;
	/** @var list<int> how many attributes each open element has, namespaces included */
	private array $open = [];
	private int $attributes = 0;

	/**
	 * @param int $maxNodes the nodes this file may have before the document has more than
	 *                      Package::MAX_NODES
	 * @throws DocumentException
	 */
	public function __construct(
		string $file,
		private readonly int $maxNodes,
	) {
		$this->reader = new \XMLReader();
		// UTF-8 whatever the file says, so libxml reads the same tags as MarkupGuard. Without NOERROR
		// and NOWARNING, libxml keeps every error of a malformed file in memory or reports it as a PHP
		// warning with the path of the temporary file.
		if (!$this->reader->open($file, 'UTF-8', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
			throw DocumentException::damaged();
		}
	}

	/**
	 * Moves to the next event. False after the end of the top element.
	 *
	 * @throws DocumentException when the XML ends early, is malformed, or is over a limit
	 */
	public function read(): bool {
		if ($this->emptyElement) {
			$this->emptyElement = false;
			$this->event = self::END;
			return true;
		}
		if ($this->done) {
			return false;
		}
		if (!$this->reader->read()) {
			throw DocumentException::damaged();
		}
		switch ($this->reader->nodeType) {
			case \XMLReader::ELEMENT:
				$this->countNode();
				$this->event = self::START;
				$this->name = $this->reader->localName;
				$this->start();
				break;
			case \XMLReader::END_ELEMENT:
				$this->event = self::END;
				$this->name = $this->reader->localName;
				$this->attributes -= (int)array_pop($this->open);
				$this->done = $this->open === [];
				break;
			case \XMLReader::CDATA:
				$this->countNode();
				$this->event = self::TEXT;
				break;
			case \XMLReader::TEXT:
			case \XMLReader::WHITESPACE:
			case \XMLReader::SIGNIFICANT_WHITESPACE:
				$this->event = self::TEXT;
				break;
			default:
				$this->countNode();
				$this->event = self::OTHER;
		}
		return true;
	}

	/**
	 * On START: leaves out what the element holds, and its END. The limits count it all the same.
	 *
	 * @throws DocumentException
	 */
	public function skip(): void {
		if ($this->emptyElement) {
			$this->emptyElement = false;
			return;
		}
		$around = count($this->open) - 1;
		while (count($this->open) > $around) {
			$this->read();
		}
	}

	/** On TEXT: the text. */
	public function text(): string {
		return $this->reader->value;
	}

	/** On START: the namespace of the element. */
	public function namespace(): string {
		return $this->reader->namespaceURI;
	}

	/**
	 * On START: an attribute.
	 *
	 * @param string $namespace "" for an attribute without a prefix, as nearly all in OOXML
	 */
	public function attribute(string $name, string $namespace = ''): ?string {
		return $namespace === '' ? $this->reader->getAttribute($name) : $this->reader->getAttributeNs($name, $namespace);
	}

	/**
	 * On START in OOXML: r:id, the relationship that names another part. OOXML has two sets of
	 * namespaces, so this looks at the end of the name.
	 */
	public function relationshipId(): string {
		$id = '';
		while ($id === '' && $this->reader->moveToNextAttribute()) {
			if ($this->reader->localName === 'id' && str_ends_with($this->reader->namespaceURI, '/relationships')) {
				$id = $this->reader->value;
			}
		}
		$this->reader->moveToElement();
		return $id;
	}

	/**
	 * On START: a count from an attribute, such as number-columns-repeated. 1 when it is missing.
	 */
	public function count(string $name, string $namespace): int {
		return max(1, min(2 ** 31, (int)($this->attribute($name, $namespace) ?? '1')));
	}

	private function countNode(): void {
		if (++$this->nodes > $this->maxNodes) {
			throw DocumentException::limit('XML nodes', Package::MAX_NODES);
		}
	}

	private function start(): void {
		$this->emptyElement = $this->reader->isEmptyElement;
		if ($this->emptyElement) {
			$this->done = $this->open === [];
			return;
		}
		if (count($this->open) >= self::MAX_DEPTH) {
			throw DocumentException::limit('levels of nested elements', self::MAX_DEPTH);
		}
		// libxml looks through every open namespace for each element, so what counts is their sum.
		$count = $this->reader->attributeCount;
		$this->attributes += $count;
		if ($this->attributes > self::MAX_OPEN_ATTRIBUTES) {
			throw DocumentException::limit('attributes on nested elements', self::MAX_OPEN_ATTRIBUTES);
		}
		$this->open[] = $count;
	}
}
