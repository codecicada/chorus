<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Command;

use OCA\Chorus\Grants\FallbackGrant;
use OCA\Chorus\Grants\GrantInput;
use OCA\Chorus\Grants\GrantStore;
use OCA\Chorus\Grants\InvalidGrantInputException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class GrantList extends Command {
	public function __construct(
		private GrantStore $store,
		private GrantInput $grantInput,
		private FallbackGrant $fallback,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this
			->setName('chorus:grant:list')
			->setDescription('List the grants on apps\' MCP tools')
			->addArgument('app', InputArgument::OPTIONAL, 'Only the grants of this app')
			->addOption('output', null, InputOption::VALUE_REQUIRED, 'plain or json', 'plain');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$appId = $input->getArgument('app');
		try {
			$appId = $appId === null ? null : $this->grantInput->app((string)$appId);
		} catch (InvalidGrantInputException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}

		$rows = [];
		foreach ($this->store->list($appId) as $grant) {
			$rows[] = $grant->toArray();
		}

		if ($input->getOption('output') === 'json') {
			$output->writeln(json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
			return 0;
		}
		if ($rows === []) {
			$output->writeln('No grants. Every user gets ' . $this->fallback->level()->value . ' on every app.');
			return 0;
		}
		$table = new Table($output);
		$table->setHeaders(['App', 'Target', 'Id', 'Level']);
		foreach ($rows as $row) {
			$table->addRow([$row['app'], $row['target'], $row['id'] ?? '-', $row['level']]);
		}
		$table->render();
		$output->writeln('Apps without a grant: ' . $this->fallback->level()->value . ' (the fallback grant).');
		return 0;
	}
}
