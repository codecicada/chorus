<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Command;

use OCA\Chorus\OAuth\TokenService;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ chorus:oauth:revoke <user> (spec: oauth, "Token lifecycle").
 */
class OAuthRevoke extends Command {
	public function __construct(
		private TokenService $tokens,
		private IUserManager $userManager,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this
			->setName('chorus:oauth:revoke')
			->setDescription('Revoke every OAuth code and token of a user, for every MCP client')
			->addArgument('user', InputArgument::REQUIRED, 'The user id');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$uid = (string)$input->getArgument('user');
		// A deleted user's rows are already gone, so an unknown id is most likely a typo.
		if (!$this->userManager->userExists($uid)) {
			$output->writeln('<error>Not found: user ' . $uid . '</error>');
			return 1;
		}
		$count = $this->tokens->revokeUser($uid);
		$output->writeln('Revoked ' . $count . ' codes and tokens of ' . $uid);
		return 0;
	}
}
