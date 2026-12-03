<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Command;

use OCA\Chorus\Grants\FallbackGrant;
use OCA\Chorus\Grants\InvalidGrantInputException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ chorus:grant:fallback [<level>] (spec: grants, "Fallback grant").
 */
class GrantFallback extends Command {
	public function __construct(
		private FallbackGrant $fallback,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this
			->setName('chorus:grant:fallback')
			->setDescription('Print or set the grant of apps without any grant: none or read')
			->addArgument('level', InputArgument::OPTIONAL, 'none or read; omit to print the current fallback');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$level = $input->getArgument('level');
		if ($level === null) {
			$output->writeln($this->fallback->level()->value);
			return 0;
		}
		try {
			$output->writeln($this->fallback->set((string)$level)->value);
		} catch (InvalidGrantInputException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}
		return 0;
	}
}
