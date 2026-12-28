<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Controller;

use OCA\Chorus\AppInfo\Application;
use OCA\Chorus\Grants\InvalidGrantInputException;
use OCA\Chorus\Grants\Level;
use OCA\Chorus\OAuth\IOAuthStore;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\AppFramework\OCSController;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The signed-in user's own MCP clients, behind the personal settings page:
 * /ocs/v2.php/apps/chorus/api/v1/oauth/clients (spec: oauth, "List own clients", "Revoke own client",
 * "Change own client's level").
 *
 * Every user, not only admins, and CSRF-protected as GrantsApiController. Each query is scoped to
 * the signed-in user, so a grant id of someone else behaves exactly like an unknown one. Writes
 * need a password confirmation and refuse app passwords, also where Nextcloud skips the former.
 */
class OAuthClientsApiController extends OCSController {
	public function __construct(
		IRequest $request,
		private IOAuthStore $store,
		private IUserSession $userSession,
		private ITimeFactory $time,
		private UserSignInGuard $userSignIn,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * The MCP clients the user approved that can still refresh their tokens, newest expiry first.
	 * maxLevel is the most the client may do, null for a client without a cap.
	 *
	 * @return DataResponse<list<array{grantId: string, clientName: string, expires: int, maxLevel: ?string}>>
	 * @throws OCSForbiddenException the user did not sign in themselves, for example an app password
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/oauth/clients')]
	public function index(): DataResponse {
		$this->userSignIn->requireUserToRead();
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null) {
			return new DataResponse([]);
		}
		$clients = [];
		/** @var array<string, string> $names one lookup per client, however many grants it holds */
		$names = [];
		foreach ($this->store->listUserGrants($userId, $this->time->getTime()) as $grant) {
			$names[$grant['clientId']] ??= $this->store->findClient($grant['clientId'])?->name ?? '';
			$clients[] = [
				'grantId' => $grant['grantId'],
				// Chosen by whoever registered the client: the page shows it as text only.
				'clientName' => $names[$grant['clientId']],
				'expires' => $grant['expires'],
				'maxLevel' => $grant['maxLevel']?->value,
			];
		}
		return new DataResponse($clients);
	}

	/**
	 * Revoke one of the user's MCP clients: every token of that consent stops working.
	 *
	 * @return DataResponse<array{revoked: true}>
	 * @throws OCSForbiddenException the user did not sign in themselves, for example an app password
	 * @throws OCSNotFoundException the grant is unknown or another user's
	 */
	#[NoAdminRequired]
	#[PasswordConfirmationRequired(strict: false)]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/oauth/clients/{grantId}')]
	public function destroy(string $grantId): DataResponse {
		$this->userSignIn->requireUserSignIn();
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null || $grantId === '' || $this->store->deleteUserGrant($userId, $grantId) === 0) {
			throw new OCSNotFoundException('No such MCP client');
		}
		return new DataResponse(['revoked' => true]);
	}

	/**
	 * Change the most one of the user's MCP clients may do, at once for every token of that consent.
	 *
	 * @return DataResponse<array{maxLevel: string}>
	 * @throws OCSBadRequestException the level is not read, write or delete
	 * @throws OCSForbiddenException the user did not sign in themselves, for example an app password
	 * @throws OCSNotFoundException the grant is unknown or another user's
	 */
	#[NoAdminRequired]
	#[PasswordConfirmationRequired(strict: false)]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/oauth/clients/{grantId}')]
	public function update(string $grantId, string $level = ''): DataResponse {
		$this->userSignIn->requireUserSignIn();
		try {
			$maxLevel = Level::chosenCap($level);
		} catch (InvalidGrantInputException $e) {
			throw new OCSBadRequestException($e->getMessage());
		}
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null || $grantId === '' || !$this->store->setGrantLevel($userId, $grantId, $maxLevel)) {
			throw new OCSNotFoundException('No such MCP client');
		}
		return new DataResponse(['maxLevel' => $maxLevel->value]);
	}
}
