<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Tables\Db;

/**
 * Stub of the Tables app (2.5.0), for unit tests only: the provider mocks it. The app answers most getters through __call. Only what Chorus uses,
 * with the app's signatures.
 */
class Column {
	public const TYPE_META_CREATED_BY = -2;
	public const TYPE_META_UPDATED_BY = -3;
	public const TYPE_META_CREATED_AT = -4;
	public const TYPE_META_UPDATED_AT = -5;

	public const TYPE_SELECTION = 'selection';
	public const TYPE_TEXT = 'text';
	public const TYPE_NUMBER = 'number';
	public const TYPE_DATETIME = 'datetime';
	public const TYPE_USERGROUP = 'usergroup';

	public function getId(): int {
		return 0;
	}

	public function getTitle(): string {
		return '';
	}

	public function getType(): string {
		return self::TYPE_TEXT;
	}

	public function getSubtype(): ?string {
		return null;
	}

	public function getDescription(): ?string {
		return null;
	}

	public function getMandatory(): ?bool {
		return null;
	}

	public function getTextDefault(): ?string {
		return null;
	}

	public function getTextMaxLength(): ?int {
		return null;
	}

	public function getTextUnique(): ?bool {
		return null;
	}

	public function getTextAllowedPattern(): ?string {
		return null;
	}

	public function getNumberDefault(): ?float {
		return null;
	}

	public function getNumberMin(): ?float {
		return null;
	}

	public function getNumberMax(): ?float {
		return null;
	}

	public function getNumberDecimals(): ?int {
		return null;
	}

	public function getNumberPrefix(): ?string {
		return null;
	}

	public function getNumberSuffix(): ?string {
		return null;
	}

	public function getDatetimeDefault(): ?string {
		return null;
	}

	public function getSelectionDefault(): ?string {
		return null;
	}

	public function getSelectionOptionsArray(): ?array {
		return null;
	}

	public function getUsergroupMultipleItems(): ?bool {
		return null;
	}

	public function getUsergroupSelectUsers(): ?bool {
		return null;
	}

	public function getUsergroupSelectGroups(): ?bool {
		return null;
	}

	public function getUsergroupSelectTeams(): ?bool {
		return null;
	}
}
