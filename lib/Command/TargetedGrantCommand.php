<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Command;

use OCA\Chorus\Grants\Grant;
use OCA\Chorus\Grants\GrantStore;
use OCA\Chorus\Tools\ToolRegistry;
use OCP\IGroupManager;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Shared parts of the commands that act on one grant: the app argument and exactly one target.
 */
abstract class TargetedGrantCommand extends Command {
	public function __construct(
		protected GrantStore $store,
		private IUserManager $userManager,
		private IGroupManager $groupManager,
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
	 * @throws GrantCommandException
	 */
	protected function app(InputInterface $input): string {
		return self::validApp((string)$input->getArgument('app'));
	}

	/**
	 * @throws GrantCommandException
	 */
	public static function validApp(string $appId): string {
		if (!preg_match(ToolRegistry::APP_ID_PATTERN, $appId)) {
			throw new GrantCommandException('Invalid app id: ' . $appId);
		}
		return $appId;
	}

	/**
	 * @return array{Grant::TARGET_*, ?string} target type and id
	 * @throws GrantCommandException
	 */
	protected function target(InputInterface $input): array {
		$user = $input->getOption('user');
		$group = $input->getOption('group');
		$default = (bool)$input->getOption('default');
		if (count(array_filter([$user !== null, $group !== null, $default])) !== 1) {
			throw new GrantCommandException('Give exactly one of --user, --group or --default');
		}
		if ($user !== null) {
			$user = (string)$user;
			if (!$this->userManager->userExists($user)) {
				throw new GrantCommandException('Unknown user: ' . $user);
			}
			return [Grant::TARGET_USER, $user];
		}
		if ($group !== null) {
			$group = (string)$group;
			if (!$this->groupManager->groupExists($group)) {
				throw new GrantCommandException('Unknown group: ' . $group);
			}
			return [Grant::TARGET_GROUP, $group];
		}
		return [Grant::TARGET_DEFAULT, null];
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
