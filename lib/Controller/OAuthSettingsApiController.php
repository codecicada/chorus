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
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The OAuth switch on the admin page: /ocs/v2.php/apps/chorus/api/v1/oauth (spec: oauth, "OAuth switch").
 *
 * Admin only and CSRF-protected, as GrantsApiController; turning it on or off needs a recent
 * password confirmation, as the grant writes do.
 */
class OAuthSettingsApiController extends OCSController {
	public function __construct(
		IRequest $request,
		private OAuthConfig $config,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Whether OAuth sign-in is on.
	 *
	 * @return DataResponse<array{enabled: bool}>
	 */
	#[ApiRoute(verb: 'GET', url: '/api/v1/oauth')]
	public function show(): DataResponse {
		return new DataResponse(['enabled' => $this->config->isEnabled()]);
	}

	/**
	 * Turn OAuth sign-in on or off.
	 *
	 * @return DataResponse<array{enabled: bool}>
	 */
	#[ApiRoute(verb: 'POST', url: '/api/v1/oauth')]
	#[PasswordConfirmationRequired(strict: false)]
	public function update(bool $enabled): DataResponse {
		$this->config->setEnabled($enabled);
		return new DataResponse(['enabled' => $this->config->isEnabled()]);
	}
}
