<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Controller;

use OCA\Chorus\AppClients\AppClient;
use OCA\Chorus\AppClients\IAppClientStore;
use OCA\Chorus\AppInfo\Application;
use OCA\Chorus\Grants\InvalidGrantInputException;
use OCA\Chorus\Grants\Level;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\ISession;
use OCP\IUserSession;

/**
 * The signed-in user's own clients that use an app password, behind the personal settings page:
 * /ocs/v2.php/apps/chorus/api/v1/app-clients (spec: app-clients, "List own app passwords", "Change
 * own app password's level").
 *
 * Every user, not only admins, and CSRF-protected as OAuthClientsApiController. Each query is
 * scoped to the signed-in user, so a token id of someone else behaves exactly like an unknown one.
 * Revoking an app password is Nextcloud's, under Settings → Security.
 */
class AppClientsApiController extends OCSController {
	public function __construct(
		IRequest $request,
		private IAppClientStore $store,
		private IUserSession $userSession,
		private ISession $session,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * The app passwords that signed in to Chorus, last used first. maxLevel is the most the client
	 * may do, null for a client without a limit.
	 *
	 * @return DataResponse<list<array{tokenId: int, name: string, lastUsed: int, maxLevel: ?string}>>
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/app-clients')]
	public function index(): DataResponse {
		$userId = $this->userSession->getUser()?->getUID();
		return new DataResponse($userId === null ? [] : array_map(static fn (AppClient $client): array => [
			'tokenId' => $client->tokenId,
			// Chosen by whoever made the app password, often the client itself: the page shows it as text only.
			'name' => $client->name,
			'lastUsed' => $client->lastUsed,
			'maxLevel' => $client->maxLevel?->value,
		], $this->store->listUser($userId)));
	}

	/**
	 * Change the most one of the user's app-password clients may do, from its next request on.
	 *
	 * @return DataResponse<array{maxLevel: string}>
	 * @throws OCSBadRequestException the level is not read, write or delete
	 * @throws OCSForbiddenException the request is signed in with an app password or a Bearer token
	 * @throws OCSNotFoundException the app password is unknown to Chorus or another user's
	 */
	#[NoAdminRequired]
	#[PasswordConfirmationRequired(strict: false)]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/app-clients/{tokenId}')]
	public function update(int $tokenId, string $level = ''): DataResponse {
		// Nextcloud's session key for an app-password sign-in. Nextcloud skips the password
		// confirmation for some user backends and IP ranges, so it is not enough on its own. A one-time
		// login token or a sign-in app's token leaves no such key, so no Bearer header is accepted.
		if ($this->session->exists('app_password') || preg_match('/^Bearer\b/i', $this->request->getHeader('Authorization')) === 1) {
			throw new OCSForbiddenException('An app password or token cannot change what a client may do');
		}
		try {
			$maxLevel = Level::chosenCap($level);
		} catch (InvalidGrantInputException $e) {
			throw new OCSBadRequestException($e->getMessage());
		}
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null || !$this->store->setLevel($userId, $tokenId, $maxLevel)) {
			throw new OCSNotFoundException('No such app password');
		}
		return new DataResponse(['maxLevel' => $maxLevel->value]);
	}
}
