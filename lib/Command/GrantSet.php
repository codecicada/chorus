<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Command;

use OCA\Chorus\Grants\Level;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class GrantSet extends TargetedGrantCommand {
	protected function configure(): void {
		$this
			->setName('chorus:grant:set')
			->setDescription('Set what a user, a group or everyone may do with an app\'s MCP tools');
		$this->addAppAndTarget();
		$this->addArgument('level', InputArgument::REQUIRED, 'none, read, write or delete');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$appId = $this->app($input);
			$name = (string)$input->getArgument('level');
			$level = Level::tryFrom($name) ?? throw new GrantCommandException('Unknown level: ' . $name);
			$target = $this->target($input);
		} catch (GrantCommandException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}

		$this->store->set($target[0], $target[1], $appId, $level);
		$output->writeln('Set ' . self::describe($target, $appId) . ' to ' . $level->value);
		return 0;
	}
}
