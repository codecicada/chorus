<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\AppInfo;

use OCA\Chorus\Capabilities;
use OCA\Chorus\Listener\RegisterBundledProviders;
use OCA\Chorus\Listener\RemoveGrantsOfDeletedTarget;
use OCA\Chorus\Provider\RegisterToolProvidersEvent;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'chorus';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerCapability(Capabilities::class);
		// Chorus registers the providers it incubates through the same event that other apps use.
		$context->registerEventListener(RegisterToolProvidersEvent::class, RegisterBundledProviders::class);
		$context->registerEventListener(UserDeletedEvent::class, RemoveGrantsOfDeletedTarget::class);
		$context->registerEventListener(GroupDeletedEvent::class, RemoveGrantsOfDeletedTarget::class);
	}

	public function boot(IBootContext $context): void {
	}
}
