<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Log;

use OCA\Chorus\Log\ClientFinder;
use OCA\Chorus\Log\ToolCallLog;
use OCA\Chorus\Mcp\Caller;
use OCA\Chorus\Tests\Unit\OAuth\FakeOAuthStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Authentication\Token\IProvider;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ISession;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Psr\Log\LoggerInterface;

/**
 * Builds a ToolCallLog that writes to a FakeToolCallStore, for tests that extend TestCase.
 */
trait BuildsToolCallLog {
	private ?FakeToolCallStore $calls = null;
	/** @var list<CriticalActionPerformedEvent> */
	private array $audited = [];
	private ?\Throwable $auditFailure = null;

	private function toolCallLog(?LoggerInterface $logger = null, ?Caller $caller = null, ?FakeOAuthStore $oauth = null): ToolCallLog {
		$this->calls ??= new FakeToolCallStore();
		$logger ??= $this->createMock(LoggerInterface::class);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (Event $event): void {
			$this->assertInstanceOf(CriticalActionPerformedEvent::class, $event);
			$this->audited[] = $event;
			if ($this->auditFailure !== null) {
				throw $this->auditFailure;
			}
		});
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1_800_000_000);
		return new ToolCallLog(
			$this->calls,
			new ClientFinder($this->createMock(ISession::class), $this->createMock(IProvider::class), $oauth ?? new FakeOAuthStore(), $logger),
			$caller ?? new Caller(),
			$dispatcher,
			$time,
			$logger,
		);
	}
}
