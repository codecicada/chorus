<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Controller;

use OCA\Chorus\AppInfo\Application;
use OCA\Chorus\Grants\FallbackGrant;
use OCA\Chorus\Grants\Grant;
use OCA\Chorus\Grants\GrantInput;
use OCA\Chorus\Grants\GrantStore;
use OCA\Chorus\Grants\InvalidGrantInputException;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The admin API behind the settings page: /ocs/v2.php/apps/chorus/api/v1/grants and
 * /ocs/v2.php/apps/chorus/api/v1/fallback.
 *
 * Every route is admin only and CSRF-protected because none opts out: Nextcloud's security
 * middleware refuses non-admins, and refuses a browser-session request that carries neither a
 * valid requesttoken nor the OCS-APIRequest header. Writes also need a password confirmation in
 * the last 30 minutes (non-strict: a fresh sign-in counts) and refuse app passwords, also where
 * Nextcloud skips that confirmation. Input goes through GrantInput, so refusals match the occ
 * commands word for word.
 */
class GrantsApiController extends OCSController {
	public function __construct(
		IRequest $request,
		private GrantStore $store,
		private GrantInput $grantInput,
		private FallbackGrant $fallbackGrant,
		private UserSignInGuard $userSignIn,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List grants, all of them or those of one app.
	 *
	 * @return DataResponse<list<array{app: string, target: string, id: ?string, level: string}>>
	 * @throws OCSBadRequestException
	 */
	#[ApiRoute(verb: 'GET', url: '/api/v1/grants')]
	public function index(?string $app = null): DataResponse {
		try {
			$appId = $app === null ? null : $this->grantInput->app($app);
		} catch (InvalidGrantInputException $e) {
			throw new OCSBadRequestException($e->getMessage());
		}
		return new DataResponse(array_map(static fn (Grant $grant): array => $grant->toArray(), $this->store->list($appId)));
	}

	/**
	 * Set the grant of a user, a group or the app default, like `occ chorus:grant:set`.
	 *
	 * @return DataResponse<array{app: string, target: string, id: ?string, level: string}>
	 * @throws OCSBadRequestException
	 * @throws OCSForbiddenException the user did not sign in themselves, for example an app password
	 */
	#[ApiRoute(verb: 'POST', url: '/api/v1/grants')]
	#[PasswordConfirmationRequired(strict: false)]
	public function set(string $app = '', string $level = '', ?string $user = null, ?string $group = null, bool $default = false): DataResponse {
		$this->userSignIn->requireUserSignIn();
		try {
			$appId = $this->grantInput->app($app);
			$grantLevel = $this->grantInput->level($level);
			[$type, $id] = $this->grantInput->target($user, $group, $default);
		} catch (InvalidGrantInputException $e) {
			throw new OCSBadRequestException($e->getMessage());
		}
		$this->store->set($type, $id, $appId, $grantLevel);
		return new DataResponse((new Grant($type, $id, $appId, $grantLevel))->toArray());
	}

	/**
	 * Remove the grant of a user, a group or the app default, like `occ chorus:grant:remove`.
	 * Removing a grant that does not exist succeeds with removed false.
	 *
	 * @return DataResponse<array{removed: bool}>
	 * @throws OCSBadRequestException
	 * @throws OCSForbiddenException the user did not sign in themselves, for example an app password
	 */
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/grants')]
	#[PasswordConfirmationRequired(strict: false)]
	public function remove(string $app = '', ?string $user = null, ?string $group = null, bool $default = false): DataResponse {
		$this->userSignIn->requireUserSignIn();
		try {
			$appId = $this->grantInput->app($app);
			[$type, $id] = $this->grantInput->target($user, $group, $default);
		} catch (InvalidGrantInputException $e) {
			throw new OCSBadRequestException($e->getMessage());
		}
		return new DataResponse(['removed' => $this->store->remove($type, $id, $appId)]);
	}

	/**
	 * The grant of apps without any grant, like `occ chorus:grant:fallback`.
	 *
	 * @return DataResponse<array{level: string}>
	 */
	#[ApiRoute(verb: 'GET', url: '/api/v1/fallback')]
	public function fallback(): DataResponse {
		return new DataResponse(['level' => $this->fallbackGrant->level()->value]);
	}

	/**
	 * Set the grant of apps without any grant: none or read, like `occ chorus:grant:fallback <level>`.
	 *
	 * @return DataResponse<array{level: string}>
	 * @throws OCSBadRequestException
	 * @throws OCSForbiddenException the user did not sign in themselves, for example an app password
	 */
	#[ApiRoute(verb: 'POST', url: '/api/v1/fallback')]
	#[PasswordConfirmationRequired(strict: false)]
	public function setFallback(string $level = ''): DataResponse {
		$this->userSignIn->requireUserSignIn();
		try {
			return new DataResponse(['level' => $this->fallbackGrant->set($level)->value]);
		} catch (InvalidGrantInputException $e) {
			throw new OCSBadRequestException($e->getMessage());
		}
	}
}
