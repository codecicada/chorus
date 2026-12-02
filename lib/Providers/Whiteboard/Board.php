<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Whiteboard;

use OCA\Chorus\Provider\InvalidToolArgumentException;

/**
 * A whiteboard file: Excalidraw JSON as the Whiteboard app saves it (`elements`, `files`,
 * `scrollToContent`, sometimes wrapped in `data`).
 *
 * The JSON is kept as decoded objects, not arrays, so `{}` stays `{}` and every key this class
 * does not know is written back unchanged. Only elements it adds, and the shapes an added arrow
 * binds to, change.
 */
final class Board {
	private const SHAPES = ['rectangle', 'ellipse', 'diamond'];
	private const TYPES = ['rectangle', 'ellipse', 'diamond', 'text', 'arrow'];
	private const FONT_SIZE = 20;
	private const CHAR_WIDTH = 0.6;
	private const LINE_HEIGHT = 1.25;
	private const SHAPE_WIDTH = 160;
	private const SHAPE_HEIGHT = 80;
	private const ARROW_GAP = 4;

	/**
	 * @param \stdClass $file the whole decoded file
	 * @param \stdClass $scene the object that holds `elements`: the file, or its `data`
	 */
	private function __construct(
		private \stdClass $file,
		private \stdClass $scene,
	) {
	}

	/**
	 * @throws \UnexpectedValueException when the content is not board JSON
	 */
	public static function parse(string $content): self {
		if (trim($content) === '') {
			return self::empty();
		}
		try {
			$file = json_decode($content, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
		} catch (\JsonException $e) {
			throw new \UnexpectedValueException('not JSON', 0, $e);
		}
		if (!$file instanceof \stdClass) {
			throw new \UnexpectedValueException('not an object');
		}
		// Older files wrap the scene in "data".
		$scene = isset($file->data) && $file->data instanceof \stdClass && !isset($file->elements) ? $file->data : $file;
		$scene->elements ??= [];
		if (!is_array($scene->elements)) {
			throw new \UnexpectedValueException('elements is not a list');
		}
		foreach ($scene->elements as $element) {
			if (!$element instanceof \stdClass || !is_string($element->id ?? null) || !is_string($element->type ?? null)) {
				throw new \UnexpectedValueException('an element is not an object with an id and a type');
			}
		}
		return new self($file, $scene);
	}

	/**
	 * A board as Whiteboard 2.1.2 writes a new one.
	 */
	public static function empty(): self {
		$file = new \stdClass();
		$file->elements = [];
		$file->files = [];
		$file->scrollToContent = true;
		return new self($file, $file);
	}

	public function toJson(): string {
		return json_encode($this->file, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
	}

	/**
	 * The visible elements, compact: labels folded into their shape, arrow ends as element ids,
	 * no styling, no image data.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function compact(): array {
		$labels = [];
		foreach ($this->live() as $element) {
			if ($element->type === 'text' && is_string($element->containerId ?? null)) {
				$labels[$element->containerId] = (string)($element->text ?? '');
			}
		}
		$compact = [];
		foreach ($this->live() as $element) {
			if ($element->type === 'text' && is_string($element->containerId ?? null) && isset($this->byId()[$element->containerId])) {
				continue;
			}
			$item = [
				'id' => $element->id,
				'type' => $element->type,
				'x' => $element->x ?? 0,
				'y' => $element->y ?? 0,
				'width' => $element->width ?? 0,
				'height' => $element->height ?? 0,
			];
			if ($element->type === 'text') {
				$item['text'] = (string)($element->text ?? '');
			}
			if (isset($labels[$element->id])) {
				$item['label'] = $labels[$element->id];
			}
			if ($element->type === 'arrow') {
				$item['from'] = self::bindingEnd($element->startBinding ?? null);
				$item['to'] = self::bindingEnd($element->endBinding ?? null);
			}
			$compact[] = $item;
		}
		return $compact;
	}

	/**
	 * Adds elements from the tool's element language. Checks every input before changing
	 * anything.
	 *
	 * @param list<mixed> $inputs
	 * @param \Closure(): string $newId
	 * @param int $now Unix time in milliseconds, for `updated`
	 * @return list<string> the ids of the given elements, labels left out
	 */
	public function add(array $inputs, \Closure $newId, int $now): array {
		$existing = $this->byId();
		$taken = array_fill_keys(array_map(static fn (\stdClass $e): string => $e->id, $this->scene->elements), true);
		$targets = [];
		foreach ($existing as $id => $element) {
			if (self::isTarget($element)) {
				$targets[$id] = $element;
			}
		}

		// First pass: validate and give every element an id, so arrows can point forward.
		$ids = [];
		foreach (array_values($inputs) as $i => $input) {
			if (!is_array($input)) {
				throw new InvalidToolArgumentException("elements[$i] must be an object");
			}
			$type = $input['type'] ?? null;
			if (!in_array($type, self::TYPES, true)) {
				throw new InvalidToolArgumentException("elements[$i].type must be rectangle, ellipse, diamond, text or arrow");
			}
			if ($type === 'arrow') {
				if (!is_string($input['from'] ?? null) || !is_string($input['to'] ?? null)) {
					throw new InvalidToolArgumentException("elements[$i].from and elements[$i].to are required for an arrow");
				}
			} elseif (!self::isNumber($input['x'] ?? null) || !self::isNumber($input['y'] ?? null)) {
				throw new InvalidToolArgumentException("elements[$i].x and elements[$i].y are required");
			}
			foreach (['width', 'height'] as $size) {
				if (isset($input[$size]) && (!self::isNumber($input[$size]) || $input[$size] <= 0)) {
					throw new InvalidToolArgumentException("elements[$i].$size must be a positive number");
				}
			}
			if ($type === 'text' && (!is_string($input['text'] ?? null) || trim($input['text']) === '')) {
				throw new InvalidToolArgumentException("elements[$i].text is required for a text element");
			}
			if (isset($input['text']) && !is_string($input['text'])) {
				throw new InvalidToolArgumentException("elements[$i].text must be a string");
			}
			$id = $input['id'] ?? null;
			if ($id !== null && (!is_string($id) || $id === '')) {
				throw new InvalidToolArgumentException("elements[$i].id must be a non-empty string");
			}
			if ($id !== null && isset($taken[$id])) {
				throw new InvalidToolArgumentException('Element id already used: ' . $id);
			}
			$id ??= $newId();
			$taken[$id] = true;
			$ids[$i] = $id;
		}
		foreach (array_values($inputs) as $i => $input) {
			if ($input['type'] !== 'arrow') {
				$targets[$ids[$i]] = true;
			}
		}
		foreach (array_values($inputs) as $input) {
			if ($input['type'] === 'arrow') {
				foreach ([$input['from'], $input['to']] as $end) {
					if (!isset($targets[$end])) {
						throw new InvalidToolArgumentException('Unknown element: ' . $end);
					}
				}
			}
		}

		// Second pass: build the elements. Shapes and texts first, so arrows find their ends.
		$new = [];
		$order = [];
		foreach (array_values($inputs) as $i => $input) {
			if ($input['type'] === 'arrow') {
				continue;
			}
			$element = $this->element($ids[$i], $input['type'], $input['x'], $input['y'], $now);
			if ($input['type'] === 'text') {
				[$width, $height] = self::textSize($input['text']);
				$element->width = $input['width'] ?? $width;
				$element->height = $input['height'] ?? $height;
				self::makeText($element, $input['text'], null);
				$new[$ids[$i]] = [$element];
			} else {
				$element->width = $input['width'] ?? self::SHAPE_WIDTH;
				$element->height = $input['height'] ?? self::SHAPE_HEIGHT;
				if ($input['type'] === 'rectangle') {
					$element->roundness = (object)['type' => 3];
				}
				$new[$ids[$i]] = [$element];
				if (isset($input['text']) && trim($input['text']) !== '') {
					$new[$ids[$i]][] = $this->label($element, $input['text'], $newId(), $now);
				}
			}
			$order[$i] = $ids[$i];
		}
		foreach (array_values($inputs) as $i => $input) {
			if ($input['type'] !== 'arrow') {
				continue;
			}
			$from = $new[$input['from']][0] ?? $existing[$input['from']];
			$to = $new[$input['to']][0] ?? $existing[$input['to']];
			$new[$ids[$i]] = [$this->arrow($ids[$i], $from, $to, $now)];
			$order[$i] = $ids[$i];
			foreach ([$from, $to] as $end) {
				$end->boundElements = array_merge(is_array($end->boundElements ?? null) ? $end->boundElements : [], [(object)['type' => 'arrow', 'id' => $ids[$i]]]);
				if (isset($existing[$end->id])) {
					// A changed element needs a higher version, or an open browser keeps its own copy.
					$end->version = (is_int($end->version ?? null) ? $end->version : 1) + 1;
					$end->versionNonce = self::randomInt();
					$end->updated = $now;
				}
			}
		}

		ksort($order);
		foreach ($order as $id) {
			foreach ($new[$id] as $element) {
				$this->scene->elements[] = $element;
			}
		}
		return array_values($order);
	}

	/**
	 * @return array<string, \stdClass> non-deleted elements by id
	 */
	private function byId(): array {
		$byId = [];
		foreach ($this->live() as $element) {
			$byId[$element->id] = $element;
		}
		return $byId;
	}

	/**
	 * @return list<\stdClass>
	 */
	private function live(): array {
		return array_values(array_filter($this->scene->elements, static fn (\stdClass $e): bool => ($e->isDeleted ?? false) !== true));
	}

	/**
	 * An arrow may bind to a shape or to a free text, not to an arrow, an image or a label.
	 */
	private static function isTarget(\stdClass $element): bool {
		return in_array($element->type, self::SHAPES, true)
			|| ($element->type === 'text' && !is_string($element->containerId ?? null));
	}

	private static function bindingEnd(mixed $binding): ?string {
		return $binding instanceof \stdClass && is_string($binding->elementId ?? null) ? $binding->elementId : null;
	}

	/**
	 * The fields every element carries, with Excalidraw's default styling. The browser fills in
	 * the rest; a complete element keeps it from rewriting the board on open.
	 */
	private function element(string $id, string $type, int|float $x, int|float $y, int $now): \stdClass {
		return (object)[
			'id' => $id,
			'type' => $type,
			'x' => $x,
			'y' => $y,
			'width' => 0,
			'height' => 0,
			'angle' => 0,
			'strokeColor' => '#1e1e1e',
			'backgroundColor' => 'transparent',
			'fillStyle' => 'solid',
			'strokeWidth' => 2,
			'strokeStyle' => 'solid',
			'roughness' => 1,
			'opacity' => 100,
			'groupIds' => [],
			'frameId' => null,
			'roundness' => null,
			'seed' => self::randomInt(),
			'version' => 1,
			'versionNonce' => self::randomInt(),
			'isDeleted' => false,
			'boundElements' => [],
			'updated' => $now,
			'link' => null,
			'locked' => false,
		];
	}

	private static function makeText(\stdClass $element, string $text, ?string $containerId): void {
		$element->text = $text;
		$element->originalText = $text;
		$element->fontSize = self::FONT_SIZE;
		$element->fontFamily = 1;
		$element->textAlign = $containerId === null ? 'left' : 'center';
		$element->verticalAlign = $containerId === null ? 'top' : 'middle';
		$element->containerId = $containerId;
		$element->lineHeight = self::LINE_HEIGHT;
		$element->autoResize = true;
		$element->boundElements = null;
	}

	/**
	 * A text centred in its shape, named in the shape's boundElements.
	 */
	private function label(\stdClass $shape, string $text, string $id, int $now): \stdClass {
		[$width, $height] = self::textSize($text);
		$label = $this->element($id, 'text', $shape->x + ($shape->width - $width) / 2, $shape->y + ($shape->height - $height) / 2, $now);
		$label->width = $width;
		$label->height = $height;
		self::makeText($label, $text, $shape->id);
		$shape->boundElements[] = (object)['type' => 'text', 'id' => $id];
		return $label;
	}

	/**
	 * An arrow along the line between two elements' centres, from the edge of one to the edge of
	 * the other, bound at both ends. Excalidraw does not re-route a bound arrow until an end
	 * moves, so an arrow drawn centre to centre would cross the labels.
	 */
	private function arrow(string $id, \stdClass $from, \stdClass $to, int $now): \stdClass {
		[$cx1, $cy1] = self::centre($from);
		[$cx2, $cy2] = self::centre($to);
		$length = sqrt(($cx2 - $cx1) ** 2 + ($cy2 - $cy1) ** 2);
		[$dx, $dy] = $length > 0 ? [($cx2 - $cx1) / $length, ($cy2 - $cy1) / $length] : [1.0, 0.0];
		$start = self::edgeDistance($from, $dx, $dy) + self::ARROW_GAP;
		$end = self::edgeDistance($to, $dx, $dy) + self::ARROW_GAP;
		$x1 = round($cx1 + $dx * $start, 2);
		$y1 = round($cy1 + $dy * $start, 2);
		$x2 = round($cx2 - $dx * $end, 2);
		$y2 = round($cy2 - $dy * $end, 2);
		$arrow = $this->element($id, 'arrow', $x1, $y1, $now);
		$arrow->width = abs($x2 - $x1);
		$arrow->height = abs($y2 - $y1);
		$arrow->roundness = (object)['type' => 2];
		$arrow->points = [[0, 0], [round($x2 - $x1, 2), round($y2 - $y1, 2)]];
		$arrow->lastCommittedPoint = null;
		$arrow->startBinding = (object)['elementId' => $from->id, 'focus' => 0, 'gap' => self::ARROW_GAP];
		$arrow->endBinding = (object)['elementId' => $to->id, 'focus' => 0, 'gap' => self::ARROW_GAP];
		$arrow->startArrowhead = null;
		$arrow->endArrowhead = 'arrow';
		$arrow->boundElements = null;
		return $arrow;
	}

	/**
	 * The distance from an element's centre to its outline along the unit direction (dx, dy):
	 * an ellipse, a diamond, or else the bounding box.
	 */
	private static function edgeDistance(\stdClass $element, float $dx, float $dy): float {
		$hw = max(($element->width ?? 0) / 2, 0.001);
		$hh = max(($element->height ?? 0) / 2, 0.001);
		return match ($element->type) {
			'ellipse' => 1 / sqrt(($dx / $hw) ** 2 + ($dy / $hh) ** 2),
			'diamond' => 1 / (abs($dx) / $hw + abs($dy) / $hh),
			default => min(abs($dx) > 0 ? $hw / abs($dx) : INF, abs($dy) > 0 ? $hh / abs($dy) : INF),
		};
	}

	/**
	 * @return array{int|float, int|float}
	 */
	private static function centre(\stdClass $element): array {
		return [($element->x ?? 0) + ($element->width ?? 0) / 2, ($element->y ?? 0) + ($element->height ?? 0) / 2];
	}

	/**
	 * An estimate of a text's box: the browser does not measure text written into the file, and a
	 * text without a size is invisible.
	 *
	 * @return array{float, float}
	 */
	private static function textSize(string $text): array {
		$lines = explode("\n", $text);
		$longest = max(array_map('mb_strlen', $lines));
		return [(float)($longest * self::FONT_SIZE * self::CHAR_WIDTH), (float)(count($lines) * self::FONT_SIZE * self::LINE_HEIGHT)];
	}

	private static function isNumber(mixed $value): bool {
		return is_int($value) || is_float($value);
	}

	private static function randomInt(): int {
		return random_int(1, 2147483647);
	}
}
