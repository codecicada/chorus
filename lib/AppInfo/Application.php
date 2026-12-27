<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\AppInfo;

use OCA\Chorus\AppClients\AppClientStore;
use OCA\Chorus\AppClients\IAppClientStore;
use OCA\Chorus\Capabilities;
use OCA\Chorus\Listener\RemoveAppClients;
use OCA\Chorus\Listener\RemoveGrantsOfDeletedTarget;
use OCA\Chorus\Listener\RemoveOAuthOfDeletedUser;
use OCA\Chorus\Listener\RemoveToolCallsOfDeletedUser;
use OCA\Chorus\Listener\RevokeOAuthOfChangedPassword;
use OCA\Chorus\Listener\RevokeOAuthOfDisabledUser;
use OCA\Chorus\Log\WaitingCallsMiddleware;
use OCA\Chorus\OAuth\IOAuthStore;
use OCA\Chorus\OAuth\OAuthStore;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Authentication\Events\TokenInvalidatedEvent;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\PasswordUpdatedEvent;
use OCP\User\Events\UserChangedEvent;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'chorus';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerCapability(Capabilities::class);
		$context->registerEventListener(UserDeletedEvent::class, RemoveGrantsOfDeletedTarget::class);
		$context->registerEventListener(GroupDeletedEvent::class, RemoveGrantsOfDeletedTarget::class);
		$context->registerEventListener(UserDeletedEvent::class, RemoveOAuthOfDeletedUser::class);
		$context->registerEventListener(PasswordUpdatedEvent::class, RevokeOAuthOfChangedPassword::class);
		$context->registerEventListener(UserChangedEvent::class, RevokeOAuthOfDisabledUser::class);
		$context->registerEventListener(UserDeletedEvent::class, RemoveToolCallsOfDeletedUser::class);
		$context->registerMiddleware(WaitingCallsMiddleware::class);
		$context->registerServiceAlias(IOAuthStore::class, OAuthStore::class);
		$context->registerEventListener(TokenInvalidatedEvent::class, RemoveAppClients::class);
		$context->registerEventListener(UserDeletedEvent::class, RemoveAppClients::class);
		$context->registerServiceAlias(IAppClientStore::class, AppClientStore::class);
	}

	public function boot(IBootContext $context): void {
	}
}
