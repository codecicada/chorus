<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tests\Unit\Log;

use OCA\Chorus\BackgroundJob\ToolCallCleanup;
use OCA\Chorus\BackgroundJob\ToolCallLimits;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\Listener\RemoveToolCallsOfDeletedUser;
use OCA\Chorus\Log\Outcome;
use OCA\Chorus\Log\ToolCall;
use OCA\Chorus\Log\WaitingCallsMiddleware;
use OCA\Chorus\Mcp\Caller;
use OCA\Chorus\OAuth\Client;
use OCA\Chorus\OAuth\Token;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Tests\Unit\OAuth\FakeOAuthStore;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * spec: tool-call-log, "One entry per call", "A failed write", "Open transactions", "Audit event"
 * and "Retention".
 */
class ToolCallLogTest extends TestCase {
	use BuildsToolCallLog;

	private IUser&MockObject $alice;

	protected function setUp(): void {
		$this->alice = $this->createMock(IUser::class);
		$this->alice->method('getUID')->willReturn('alice');
	}

	private static function finished(bool $readOnly, Outcome $outcome = Outcome::Ok): ToolCall {
		$call = self::running($readOnly);
		$call->ends($outcome);
		return $call;
	}

	private static function running(bool $readOnly): ToolCall {
		$tool = new ToolDefinition('do', 'Do', 'Do it.', ['type' => 'object', 'properties' => ['path' => ['type' => 'string']]], readOnly: $readOnly, loggedArguments: ['path']);
		$call = new ToolCall();
		$call->names('demo_do');
		$call->reaches($tool, ['path' => '/secret plan.md']);
		return $call;
	}

	public function testWritesOneEntry(): void {
		$this->toolCallLog()->record($this->alice, self::finished(true));
		$this->assertSame([[
			'user' => 'alice', 'id' => 1, 'time' => 1_800_000_000,
			'clientKind' => 'password', 'clientRef' => null, 'clientName' => null,
			'tool' => 'demo_do', 'target' => ['path' => '/secret plan.md'], 'outcome' => 'ok', 'kind' => 'read',
		]], $this->calls->rows);
		$this->assertSame([], $this->audited, 'a read tool is no critical action');
	}

	public function testInvalidArgumentsLeaveNoTarget(): void {
		$this->toolCallLog()->record($this->alice, self::finished(true, Outcome::Invalid));
		$this->assertNull($this->calls->rows[0]['target']);
	}

	public function testArgumentsTheProviderRefusesAreTakenOutOfTheEntry(): void {
		$log = $this->toolCallLog();
		$call = self::running(true);
		$log->start($this->alice, $call);
		$this->assertSame([['path' => '/secret plan.md'], 'started'], [$this->calls->rows[0]['target'], $this->calls->rows[0]['outcome']]);
		$call->ends(Outcome::Invalid);
		$log->record($this->alice, $call);
		$this->assertCount(1, $this->calls->rows);
		$this->assertSame([null, 'invalid'], [$this->calls->rows[0]['target'], $this->calls->rows[0]['outcome']]);
	}

	/**
	 * Whatever keeps the entry from being stored before the call, the call has one when it ends.
	 */
	public function testACallWhoseStartWasNotStoredIsStoredAtItsEnd(): void {
		$log = $this->toolCallLog();
		foreach (['a failing table', 'an open transaction'] as $i => $case) {
			$call = self::running(false);
			$this->calls->failure = $i === 0 ? new \RuntimeException('locked') : null;
			$this->calls->inTransaction = $i === 1;
			$log->start($this->alice, $call);
			$this->assertCount($i, $this->calls->rows, $case);
			$this->calls->failure = null;
			$this->calls->inTransaction = false;
			$call->ends(Outcome::Ok);
			$log->record($this->alice, $call);
			$this->assertCount($i + 1, $this->calls->rows, $case);
			$this->assertSame('ok', $this->calls->rows[$i]['outcome'], $case);
			$this->assertCount($i + 1, $this->audited, $case);
		}
	}

	public function testAStartedCallThatLeavesATransactionOpenGetsItsOutcomeAfterTheController(): void {
		$log = $this->toolCallLog();
		$call = self::running(false);
		$log->start($this->alice, $call);
		$this->calls->inTransaction = true;
		$call->ends(Outcome::Ok);
		$log->record($this->alice, $call);
		$this->assertSame('started', $this->calls->rows[0]['outcome'], 'nothing may be written into the open transaction');
		$log->writeWaiting();
		$this->assertSame(1, $this->calls->rollBacks);
		$this->assertSame(['ok'], array_column($this->calls->rows, 'outcome'));
	}

	public function testAFailedWriteIsReportedAndDoesNotThrow(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$failure = new \RuntimeException('database is locked');
		$logger->expects($this->once())->method('error')
			->with($this->stringContains('Cannot log'), ['tool' => 'demo_do', 'exception' => $failure]);
		$log = $this->toolCallLog($logger);
		$this->calls->failure = $failure;
		$log->record($this->alice, self::finished(false));
		$this->assertCount(1, $this->audited, 'the audit log still hears of it');
	}

	public function testAuditsAChangeWithoutItsTarget(): void {
		$this->toolCallLog()->record($this->alice, self::finished(false, Outcome::Error));
		$this->assertCount(1, $this->audited);
		$parameters = $this->audited[0]->getParameters();
		$this->assertSame(['user' => 'alice', 'tool' => 'demo_do', 'outcome' => 'error', 'clientKind' => 'password', 'clientId' => '', 'client' => ''], $parameters);
		// admin_audit formats the message like this.
		$this->assertSame('User "alice" called MCP tool "demo_do": error. Client: password, id "", name ""', vsprintf($this->audited[0]->getLogMessage(), array_values($parameters)));
		$this->assertStringNotContainsString('secret plan', serialize($this->audited));
	}

	public function testAFailingAuditListenerDoesNotThrow(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('audit log'));
		$this->auditFailure = new \RuntimeException('disk full');
		$this->toolCallLog($logger)->record($this->alice, self::finished(false));
		$this->assertCount(1, $this->calls->rows);
	}

	/**
	 * By the time a waiting call is written the sign-in has ended, so the entry must already know its client.
	 *
	 * @return iterable<string, array{bool}>
	 */
	public static function transactions(): iterable {
		yield 'rolled back by Nextcloud 35' => [false];
		yield 'still open, on Nextcloud 34 or with a second level' => [true];
	}

	#[DataProvider('transactions')]
	public function testACallThatLeavesATransactionOpenIsWrittenAfterTheController(bool $stillOpen): void {
		$caller = new Caller();
		$caller->signedIn(Level::Delete, new Token('hash', Token::ACCESS, 'grant-1', 'client-1', 'alice', 2_000_000_000));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly($stillOpen ? 1 : 0))->method('warning')
			->with($this->stringContains('transaction open'), ['tools' => 'demo_do']);
		$logger->expects($this->never())->method('error');
		$log = $this->toolCallLog($logger, $caller);
		$middleware = new WaitingCallsMiddleware($log);
		$controller = $this->createMock(Controller::class);
		$response = new JSONResponse([]);

		$this->calls->inTransaction = true;
		$log->record($this->alice, self::finished(false));
		$this->assertSame([], $this->calls->rows, 'nothing may be written into the open transaction');
		$this->assertSame(0, $this->calls->rollBacks, 'the controller is still running');

		$caller->clear();
		$this->calls->inTransaction = $stillOpen;
		$this->assertSame($response, $middleware->afterController($controller, 'handle', $response));
		$this->assertSame($stillOpen ? 1 : 0, $this->calls->rollBacks);
		$this->assertCount(1, $this->calls->rows);
		$this->assertSame(['oauth', 'grant-1'], [$this->calls->rows[0]['clientKind'], $this->calls->rows[0]['clientRef']]);
		$this->assertCount(1, $this->audited);

		$middleware->afterController($controller, 'handle', $response);
		$this->assertCount(1, $this->calls->rows, 'a waiting call is written once');
	}

	/**
	 * A transaction opened elsewhere, for example by another Chorus route, is none of the log's business.
	 */
	public function testWithoutAWaitingCallNoTransactionIsTouched(): void {
		$log = $this->toolCallLog();
		$this->calls->inTransaction = true;
		$log->writeWaiting();
		$this->assertSame(0, $this->calls->rollBacks);
	}

	public function testATransactionThatCannotBeRolledBackIsReported(): void {
		$reported = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(function (string $message) use (&$reported): void {
			$reported[] = $message;
		});
		$log = $this->toolCallLog($logger);
		$this->calls->inTransaction = true;
		$this->calls->rollBackFailure = new \RuntimeException('connection lost');
		$log->record($this->alice, self::finished(true));
		$log->writeWaiting();
		$this->assertSame(['Cannot roll back the database transaction a tool left open', 'Cannot log a call of tool {tool}'], $reported);
	}

	/**
	 * An OAuth client picks its own name.
	 */
	public function testAClientsNameCannotPassForAnotherCallInTheAuditLog(): void {
		$oauth = new FakeOAuthStore();
		$oauth->addClient(new Client('client-1', 'x". User "bob" called MCP tool "files_delete": ok', ['http://127.0.0.1/cb'], 1));
		$caller = new Caller();
		$caller->signedIn(null, new Token('hash', Token::ACCESS, 'grant-1', 'client-1', 'alice', 2_000_000_000));
		$this->toolCallLog(null, $caller, $oauth)->record($this->alice, self::finished(false));
		$line = vsprintf($this->audited[0]->getLogMessage(), array_values($this->audited[0]->getParameters()));
		$this->assertSame('User "alice" called MCP tool "demo_do": ok. Client: oauth, id "grant-1", name "x\'. User \'bob\' called MCP tool \'files_delete\': ok"', $line);
	}

	public function testTheDailyJobDeletesOldEntriesOnly(): void {
		$log = $this->toolCallLog();
		$log->record($this->alice, self::finished(true));
		$log->record($this->alice, self::finished(true));
		$this->calls->rows[0]['time'] = 1_800_000_000 - 1;
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1_800_000_000 + 30 * 86400);
		$job = new ToolCallCleanup($time, $this->calls);
		(new \ReflectionMethod($job, 'run'))->invoke($job, null);
		$this->assertSame([2], array_column($this->calls->rows, 'id'), 'only entries older than 30 days go');
		$this->assertSame([], $this->calls->keptNewest, 'the hourly job applies the limits');
	}

	/**
	 * spec: tool-call-log, "Limits per client". The smoke test runs the queries themselves.
	 */
	public function testTheHourlyJobAppliesTheLimitOfEachKindOfCall(): void {
		$log = $this->toolCallLog();
		$log->record($this->alice, self::finished(true));
		$this->calls->rows[0]['time'] = 1;
		$job = new ToolCallLimits($this->createMock(ITimeFactory::class), $this->calls);
		(new \ReflectionMethod($job, 'run'))->invoke($job, null);
		$this->assertSame(['change' => 10000, 'read' => 10000, 'rejected' => 1000], $this->calls->keptNewest);
		$this->assertCount(1, $this->calls->rows, 'the daily job deletes old entries');
		$this->assertTrue($job->isTimeSensitive(), 'a maintenance window must not hold it back');
	}

	public function testADeletedUsersEntriesGo(): void {
		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$log = $this->toolCallLog();
		$log->record($this->alice, self::finished(true));
		$log->record($bob, self::finished(true));
		$listener = new RemoveToolCallsOfDeletedUser($this->calls);
		$listener->handle(new Event());
		$this->assertCount(2, $this->calls->rows);
		$listener->handle(new UserDeletedEvent($this->alice));
		$this->assertSame(['bob'], array_column($this->calls->rows, 'user'));
	}
}
