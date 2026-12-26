<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Controller;

use OCA\Chorus\AppInfo\Application;
use OCA\Chorus\OAuth\OAuthConfig;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The OAuth and registration switches on the admin page: /ocs/v2.php/apps/chorus/api/v1/oauth
 * (spec: oauth, "OAuth switch" and "Registration switch").
 *
 * Admin only and CSRF-protected, as GrantsApiController; turning it on or off needs a recent
 * password confirmation and no app password, as the grant writes do.
 */
class OAuthSettingsApiController extends OCSController {
	public function __construct(
		IRequest $request,
		private OAuthConfig $config,
		private UserSignInGuard $userSignIn,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Whether OAuth sign-in and client registration are on.
	 *
	 * @return DataResponse<array{enabled: bool, registration: bool}>
	 */
	#[ApiRoute(verb: 'GET', url: '/api/v1/oauth')]
	public function show(): DataResponse {
		return $this->state();
	}

	/**
	 * Turn OAuth sign-in on or off, and client registration when given.
	 *
	 * @param ?bool $registration null leaves client registration as it is
	 * @return DataResponse<array{enabled: bool, registration: bool}>
	 * @throws OCSForbiddenException the user did not sign in themselves, for example an app password
	 */
	#[ApiRoute(verb: 'POST', url: '/api/v1/oauth')]
	#[PasswordConfirmationRequired(strict: false)]
	public function update(bool $enabled, ?bool $registration = null): DataResponse {
		$this->userSignIn->requireUserSignIn();
		$this->config->setEnabled($enabled);
		if ($registration !== null) {
			$this->config->setRegistrationEnabled($registration);
		}
		return $this->state();
	}

	/**
	 * @return DataResponse<array{enabled: bool, registration: bool}>
	 */
	private function state(): DataResponse {
		return new DataResponse(['enabled' => $this->config->isEnabled(), 'registration' => $this->config->isRegistrationEnabled()]);
	}
}
