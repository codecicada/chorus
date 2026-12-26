<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Controller;

use OCA\Chorus\AppInfo\Application;
use OCA\Chorus\Log\ClientFinder;
use OCA\Chorus\Log\ToolCallStore;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUserSession;

/**
 * The signed-in user's own logged tool calls, behind the personal settings page:
 * /ocs/v2.php/apps/chorus/api/v1/tool-calls (spec: tool-call-log, "Read own entries").
 *
 * Read only: no route deletes entries, so a client cannot erase its tracks.
 */
class ToolCallsApiController extends OCSController {
	private const MAX_LIMIT = 100;

	public function __construct(
		IRequest $request,
		private ToolCallStore $store,
		private IUserSession $userSession,
		private ISession $session,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * One page of the user's entries, newest first. `next` is the `before` of the next page, null on the
	 * last one.
	 *
	 * @param int $before only entries with a lower id; 0 for the newest
	 * @param int $limit at most this many entries, from 1 to 100
	 * @return DataResponse<array{items: list<array{id: int, time: int, clientKind: string, clientRef: ?string, clientName: ?string, tool: string, target: ?array<string, mixed>, outcome: string}>, next: ?int}>
	 * @throws OCSForbiddenException the request was signed in with an app password or a Bearer token
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/tool-calls')]
	public function index(int $before = 0, int $limit = 50): DataResponse {
		// An MCP client holds an app password, or a Bearer token of a sign-in app: it must not read what
		// the user's other clients did.
		if ($this->session->exists(ClientFinder::APP_PASSWORD_KEY) || preg_match('/^Bearer\s/i', $this->request->getHeader('Authorization')) === 1) {
			throw new OCSForbiddenException('App passwords and access tokens cannot read this list');
		}
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null) {
			return new DataResponse(['items' => [], 'next' => null]);
		}
		$limit = max(1, min(self::MAX_LIMIT, $limit));
		$items = $this->store->page($userId, max(0, $before), $limit + 1);
		$more = count($items) > $limit;
		$items = array_slice($items, 0, $limit);
		return new DataResponse(['items' => $items, 'next' => $more ? $items[$limit - 1]['id'] : null]);
	}
}
