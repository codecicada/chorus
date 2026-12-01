<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Command;

use OCA\Chorus\Grants\Grant;
use OCA\Chorus\Grants\GrantInput;
use OCA\Chorus\Grants\GrantStore;
use OCA\Chorus\Grants\InvalidGrantInputException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Shared parts of the commands that act on one grant: the app argument and exactly one target.
 * The checks themselves live in GrantInput, which the admin API uses too.
 */
abstract class TargetedGrantCommand extends Command {
	public function __construct(
		protected GrantStore $store,
		protected GrantInput $grantInput,
	) {
		parent::__construct();
	}

	protected function addAppAndTarget(): void {
		$this
			->addArgument('app', InputArgument::REQUIRED, 'App id, for example files')
			->addOption('user', null, InputOption::VALUE_REQUIRED, 'Grant of this user')
			->addOption('group', null, InputOption::VALUE_REQUIRED, 'Grant of this group')
			->addOption('default', null, InputOption::VALUE_NONE, 'Default grant of the app');
	}

	/**
	 * @throws InvalidGrantInputException
	 */
	protected function app(InputInterface $input): string {
		return $this->grantInput->app((string)$input->getArgument('app'));
	}

	/**
	 * @return array{Grant::TARGET_*, ?string} target type and id
	 * @throws InvalidGrantInputException
	 */
	protected function target(InputInterface $input): array {
		$user = $input->getOption('user');
		$group = $input->getOption('group');
		return $this->grantInput->target(
			$user === null ? null : (string)$user,
			$group === null ? null : (string)$group,
			(bool)$input->getOption('default'),
		);
	}

	/**
	 * @param array{string, ?string} $target
	 */
	protected static function describe(array $target, string $appId): string {
		return match ($target[0]) {
			Grant::TARGET_USER => 'user ' . $target[1] . ' on ' . $appId,
			Grant::TARGET_GROUP => 'group ' . $target[1] . ' on ' . $appId,
			default => 'the default of ' . $appId,
		};
	}
}
