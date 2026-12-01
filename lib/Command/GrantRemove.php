<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Command;

use OCA\Chorus\Grants\InvalidGrantInputException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class GrantRemove extends TargetedGrantCommand {
	protected function configure(): void {
		$this
			->setName('chorus:grant:remove')
			->setDescription('Remove the grant of a user, a group or the app default');
		$this->addAppAndTarget();
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$appId = $this->app($input);
			$target = $this->target($input);
		} catch (InvalidGrantInputException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}

		if ($this->store->remove($target[0], $target[1], $appId)) {
			$output->writeln('Removed the grant of ' . self::describe($target, $appId));
		} else {
			$output->writeln('No grant to remove for ' . self::describe($target, $appId));
		}
		return 0;
	}
}
