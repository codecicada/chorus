<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Tools;

use OCA\Chorus\Provider\InvalidToolArgumentException;
use OCA\Chorus\Provider\IToolProvider;
use OCA\Chorus\Provider\RegisterToolProvidersEvent;
use OCA\Chorus\Provider\ToolContext;
use OCA\Chorus\Provider\ToolDefinition;
use OCA\Chorus\Provider\ToolResult;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Collects the tools of all registered providers and runs them.
 *
 * One broken provider must not break the others: every failure in a provider is logged and that
 * provider, or that one tool, is left out.
 */
class ToolRegistry {
	private const TOOL_NAME_PATTERN = '/^[a-z0-9][a-z0-9_]{0,47}$/';
	private const APP_ID_PATTERN = '/^[a-z0-9_]{1,64}$/';

	/** @var array<string, array{class: class-string<IToolProvider>, bundled: bool}>|null */
	private ?array $registrations = null;

	public function __construct(
		private IEventDispatcher $eventDispatcher,
		private ContainerInterface $container,
		private IAppManager $appManager,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * The MCP tool list for one user.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function listTools(IUser $user): array {
		$tools = [];
		foreach ($this->catalog($user) as $publicName => $entry) {
			$tool = $entry['tool'];
			$tools[] = [
				'name' => $publicName,
				'title' => $tool->title,
				'description' => $tool->description,
				'inputSchema' => $this->normalizeSchema($tool->inputSchema),
				'annotations' => [
					'title' => $tool->title,
					'readOnlyHint' => $tool->readOnly,
					'destructiveHint' => !$tool->readOnly && $tool->destructive,
					'idempotentHint' => $tool->readOnly || $tool->idempotent,
					// The tools act on this Nextcloud instance only.
					'openWorldHint' => false,
				],
			];
		}
		return $tools;
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @throws UnknownToolException when the user has no tool with this name
	 */
	public function callTool(string $publicName, array $arguments, IUser $user): ToolResult {
		$entry = $this->catalog($user)[$publicName] ?? null;
		if ($entry === null) {
			throw new UnknownToolException('Unknown tool: ' . $publicName);
		}

		$required = $entry['tool']->inputSchema['required'] ?? [];
		foreach (is_array($required) ? $required : [] as $key) {
			if (is_string($key) && !array_key_exists($key, $arguments)) {
				return ToolResult::error('Missing required argument: ' . $key);
			}
		}

		try {
			return $entry['provider']->callTool($entry['tool']->name, $arguments, new ToolContext($user));
		} catch (InvalidToolArgumentException $e) {
			return ToolResult::error($e->getMessage());
		} catch (\Throwable $e) {
			$this->logger->error('Tool {tool} of app {app} failed', [
				'tool' => $entry['tool']->name,
				'app' => $entry['appId'],
				'exception' => $e,
			]);
			return ToolResult::error('The tool failed. The Nextcloud log has the details.');
		}
	}

	/**
	 * @return array<string, array{appId: string, provider: IToolProvider, tool: ToolDefinition}> keyed by public tool name
	 */
	private function catalog(IUser $user): array {
		$context = new ToolContext($user);
		$catalog = [];
		foreach ($this->registrations() as $appId => $registration) {
			if (!preg_match(self::APP_ID_PATTERN, $appId)) {
				$this->logger->warning('Ignoring tool provider with invalid app id {app}', ['app' => $appId]);
				continue;
			}
			if (!$this->appManager->isEnabledForUser($appId, $user)) {
				continue;
			}
			$provider = $this->resolve($appId, $registration['class']);
			if ($provider === null) {
				continue;
			}
			try {
				$tools = $provider->getTools($context);
			} catch (\Throwable $e) {
				$this->logger->error('Tool provider of app {app} failed to list its tools', ['app' => $appId, 'exception' => $e]);
				continue;
			}
			foreach ($tools as $tool) {
				if (!$tool instanceof ToolDefinition || !preg_match(self::TOOL_NAME_PATTERN, $tool->name)) {
					$this->logger->warning('Ignoring an invalid tool definition from app {app}', ['app' => $appId]);
					continue;
				}
				$publicName = $appId . '_' . $tool->name;
				if (isset($catalog[$publicName])) {
					$this->logger->warning('Ignoring duplicate tool {tool}', ['tool' => $publicName]);
					continue;
				}
				$catalog[$publicName] = ['appId' => $appId, 'provider' => $provider, 'tool' => $tool];
			}
		}
		return $catalog;
	}

	/**
	 * @return array<string, array{class: class-string<IToolProvider>, bundled: bool}>
	 */
	private function registrations(): array {
		if ($this->registrations === null) {
			$event = new RegisterToolProvidersEvent();
			$this->eventDispatcher->dispatchTyped($event);
			$this->registrations = $event->getProviders();
		}
		return $this->registrations;
	}

	private function resolve(string $appId, string $class): ?IToolProvider {
		try {
			$provider = $this->container->get($class);
		} catch (\Throwable $e) {
			$this->logger->error('Cannot build tool provider {class} of app {app}', ['class' => $class, 'app' => $appId, 'exception' => $e]);
			return null;
		}
		if (!$provider instanceof IToolProvider) {
			$this->logger->warning('Tool provider {class} of app {app} does not implement IToolProvider', ['class' => $class, 'app' => $appId]);
			return null;
		}
		return $provider;
	}

	/**
	 * MCP requires an object schema. An empty "properties" array must encode as {} and not as [].
	 *
	 * @param array<string, mixed> $schema
	 * @return array<string, mixed>
	 */
	private function normalizeSchema(array $schema): array {
		$schema['type'] = 'object';
		if (!isset($schema['properties']) || $schema['properties'] === []) {
			$schema['properties'] = new \stdClass();
		}
		return $schema;
	}
}
