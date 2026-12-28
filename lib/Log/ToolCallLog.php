<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Log;

use OCA\Chorus\Mcp\Caller;
use OCA\Chorus\OAuth\Token;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Psr\Log\LoggerInterface;

/**
 * Records what each user's MCP clients did (spec: tool-call-log): one entry per call in Chorus's own
 * table, stored before the provider runs, and an audit event for Nextcloud's admins when a write or
 * delete tool ran.
 *
 * Nothing here throws. A call that worked must not fail because its entry could not be written, so
 * a failure goes to the Nextcloud log.
 *
 * A provider can leave a database transaction open. An entry written into it would go with it, since
 * nothing commits it any more: Nextcloud 35 rolls it back once the controller has returned
 * (OC\AppFramework\Http\Dispatcher), and on 34 it ends with the database connection. Such a call
 * waits, and WaitingCallsMiddleware writes it once the controller has returned.
 */
class ToolCallLog {
	public const KEEP_DAYS = 30;

	/** @var list<array{string, int, ?Token, ToolCall}> */
	private array $waiting = [];

	public function __construct(
		private ToolCallStore $store,
		private ClientFinder $clients,
		private Caller $caller,
		private IEventDispatcher $eventDispatcher,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Stores the entry of a call whose provider is about to run, so that the call is in the log even if
	 * it never ends. record() gives the entry its outcome. When nothing can be stored now, record()
	 * stores the whole entry, and reports it when that fails too.
	 */
	public function start(IUser $user, ToolCall $call): void {
		try {
			if ($this->store->inTransaction()) {
				return;
			}
			$client = $this->clients->find($this->caller->token());
			$id = $this->store->add($user->getUID(), $this->time->getTime(), $client, $call->tool(), $call->target(), Outcome::Started, $call->kind());
			$call->isStoredAs($id, $client);
		} catch (\Throwable) {
		}
	}

	/**
	 * Logs how a call ended, whether or not start() stored its entry.
	 */
	public function record(IUser $user, ToolCall $call): void {
		try {
			// Read now: the sign-in ends, and Caller forgets the token, before a waiting call is written.
			$entry = [$user->getUID(), $this->time->getTime(), $this->caller->token(), $call];
			if ($this->store->inTransaction()) {
				$this->waiting[] = $entry;
				return;
			}
			$this->write(...$entry);
		} catch (\Throwable $e) {
			$this->reportLost($call, $e);
		}
	}

	/**
	 * Writes the calls that found a transaction open. Only for after the controller has returned: what
	 * is still open then is rolled back first, as Nextcloud 35 does with the innermost level itself. The
	 * tool has ended and the client's answer is fixed, so nobody is left to commit it.
	 */
	public function writeWaiting(): void {
		if ($this->waiting === []) {
			return;
		}
		$waiting = $this->waiting;
		$this->waiting = [];
		try {
			if ($this->store->inTransaction()) {
				$this->store->rollBackOpenTransaction();
				$this->logger->warning('A tool left a database transaction open. Chorus rolled it back, so its changes are lost. Tools: {tools}', [
					'tools' => implode(', ', array_map(static fn (array $entry): string => $entry[3]->tool(), $waiting)),
				]);
			}
		} catch (\Throwable $e) {
			// The entries below are then reported as lost.
			$this->logger->error('Cannot roll back the database transaction a tool left open', ['exception' => $e]);
		}
		foreach ($waiting as $entry) {
			$this->write(...$entry);
		}
	}

	private function write(string $userId, int $time, ?Token $token, ToolCall $call): void {
		$client = $call->client() ?? $this->clients->find($token);
		$entryId = $call->entryId();
		try {
			if ($entryId === null) {
				$this->store->add($userId, $time, $client, $call->tool(), $call->target(), $call->outcome(), $call->kind());
			} else {
				$this->store->finish($entryId, $call->target(), $call->outcome());
			}
			if ($this->store->inTransaction()) {
				throw new \RuntimeException('A database transaction is still open, so the entry will be rolled back');
			}
		} catch (\Throwable $e) {
			$this->reportLost($call, $e);
		}
		if (!$call->isChanging()) {
			return;
		}
		try {
			// Without the target: admins learn who changed something with which tool, not what it was. The
			// message stays constant and every parameter a string, because the listener formats it with
			// vsprintf() and Nextcloud 34 drops an entry with a null parameter.
			$this->eventDispatcher->dispatchTyped(new CriticalActionPerformedEvent(
				'User "%s" called MCP tool "%s": %s. Client: %s, id "%s", name "%s"',
				[
					'user' => $userId,
					'tool' => $call->tool(),
					'outcome' => $call->outcome()->value,
					'clientKind' => $client->kind,
					'clientId' => $client->ref ?? '',
					// Last and without quotes of its own: an OAuth client picks its name, and must not be able
					// to make the line read as someone else's call.
					'client' => str_replace('"', "'", $client->name ?? ''),
				],
			));
		} catch (\Throwable $e) {
			$this->logger->error('Cannot report a call of tool {tool} to the audit log', ['tool' => $call->tool(), 'exception' => $e]);
		}
	}

	private function reportLost(ToolCall $call, \Throwable $e): void {
		$this->logger->error('Cannot log a call of tool {tool}', ['tool' => $call->tool(), 'exception' => $e]);
	}
}
