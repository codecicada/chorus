<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Search;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\Search\ISearchBinaryOperator;
use OCP\Files\Search\ISearchComparison;
use OCP\Files\Search\ISearchOperator;
use OCP\IUser;

/**
 * files_search: one database query through Folder::search(), as WebDAV SEARCH builds one.
 */
final class FileSearch {
	private const ISO_8601 = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/';
	private const MIMETYPE = '/^[a-z0-9.+-]+(\/[a-z0-9.+_-]+)?$/i';

	/**
	 * @param array<string, mixed> $arguments
	 * @return list<array{path: string, name: string, type: string, size: int|float, mimetype: string, modified: string}>
	 */
	public static function run(Folder $home, Folder $folder, IUser $user, array $arguments, \DateTimeZone $zone): array {
		$limit = $arguments['limit'] ?? 50;
		if (!is_int($limit) || $limit < 1 || $limit > 200) {
			throw new InvalidToolArgumentException('limit must be an integer from 1 to 200');
		}
		$criteria = self::criteria($arguments, $zone);
		if ($criteria === []) {
			throw new InvalidToolArgumentException('Give at least one of name, mimetype, modifiedAfter, modifiedBefore or tag');
		}
		$operation = count($criteria) === 1 ? $criteria[0] : new BinaryOperator(ISearchBinaryOperator::OPERATOR_AND, $criteria);
		return array_values(array_map(static fn (Node $node): array => [
			'path' => ltrim((string)$home->getRelativePath($node->getPath()), '/'),
			'name' => $node->getName(),
			'type' => $node instanceof Folder ? 'folder' : 'file',
			'size' => $node->getSize(),
			'mimetype' => $node->getMimetype(),
			'modified' => (new \DateTimeImmutable('@' . $node->getMTime()))->setTimezone($zone)->format('c'),
		], $folder->search(new Query($operation, $limit, $user))));
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return list<ISearchOperator>
	 */
	private static function criteria(array $arguments, \DateTimeZone $zone): array {
		$criteria = [];
		$name = self::string($arguments, 'name');
		if ($name !== null && $name !== '') {
			// %, _ and \ in the name match themselves, as Nextcloud's escapeLikeParameter() does.
			$criteria[] = new Comparison(ISearchComparison::COMPARE_LIKE, 'name', '%' . addcslashes($name, '\\_%') . '%');
		}
		$mimetype = self::string($arguments, 'mimetype');
		if ($mimetype !== null && $mimetype !== '') {
			if (preg_match(self::MIMETYPE, $mimetype) !== 1) {
				throw new InvalidToolArgumentException('mimetype must be a type such as application/pdf, or a group such as image');
			}
			$criteria[] = str_contains($mimetype, '/')
				? new Comparison(ISearchComparison::COMPARE_EQUAL, 'mimetype', strtolower($mimetype))
				: new Comparison(ISearchComparison::COMPARE_LIKE, 'mimetype', strtolower($mimetype) . '/%');
		}
		foreach (['modifiedAfter' => ISearchComparison::COMPARE_GREATER_THAN_EQUAL, 'modifiedBefore' => ISearchComparison::COMPARE_LESS_THAN] as $key => $type) {
			$value = self::string($arguments, $key);
			if ($value !== null && $value !== '') {
				$criteria[] = new Comparison($type, 'mtime', self::timestamp($key, $value, $zone));
			}
		}
		$tag = self::string($arguments, 'tag');
		if ($tag !== null && $tag !== '') {
			$criteria[] = new Comparison(ISearchComparison::COMPARE_EQUAL, 'systemtag', $tag);
		}
		return $criteria;
	}

	/**
	 * A date or date-time; without an offset, in the user's time zone, a date as midnight there.
	 */
	private static function timestamp(string $key, string $value, \DateTimeZone $zone): int {
		$time = preg_match(self::ISO_8601, $value) === 1 ? date_create_immutable($value, $zone) : false;
		$errors = \DateTimeImmutable::getLastErrors();
		if ($time === false || ($errors !== false && $errors['warning_count'] > 0)) {
			throw new InvalidToolArgumentException($key . ' must be an ISO 8601 date or date-time');
		}
		if (strlen($value) === 10) {
			$time = $time->setTime(0, 0);
		}
		return $time->getTimestamp();
	}

	/**
	 * @param array<string, mixed> $arguments
	 */
	private static function string(array $arguments, string $key): ?string {
		$value = $arguments[$key] ?? null;
		if ($value !== null && !is_string($value)) {
			throw new InvalidToolArgumentException($key . ' must be a string');
		}
		return $value;
	}
}
