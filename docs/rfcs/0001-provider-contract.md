# RFC-0001: Provider contract

- **Status:** draft, open for review
- **Contract version:** 0.1.0
- **Author:** Yannick Lescure

## Summary

Nextcloud apps register MCP tools with Chorus through a typed event. Each app implements one
interface, `IToolProvider`, and keeps the code next to the services it calls. Chorus handles the
protocol, the sign-in, the tool names and the checks.

## Motivation

Existing MCP servers for Nextcloud keep every app's tools in one repository. That repository then
calls the internal classes of other apps. When an app changes its internals, the MCP server breaks,
and the app's team does not know. The tools also wait for one maintainer's review.

When each app owns its tools, the team that changes a service fixes its tools in the same pull
request. Maintenance grows with the number of apps instead of with one person's time.

## The contract

All contract types live in the `OCA\Chorus\Provider` namespace:

| Type | Role |
|---|---|
| `RegisterToolProvidersEvent` | Chorus dispatches it once per request. Apps call `register($appId, $providerClass)`. |
| `IToolProvider` | `getTools(ToolContext): list<ToolDefinition>` and `callTool(string, array, ToolContext): ToolResult`. |
| `ToolDefinition` | Name, title, description, JSON Schema, and the hints `readOnly`, `destructive`, `idempotent`. |
| `ToolResult` | `text()`, `data()` or `error()`. |
| `ToolContext` | The calling user. |
| `InvalidToolArgumentException` | Thrown by a provider for a wrong argument. The client sees the message. |
| `Contract::VERSION` | The contract version, `0.1.0`. |

### Registering, from the app's side

```php
// lib/AppInfo/Application.php, in register()
$context->registerEventListener(
    \OCA\Chorus\Provider\RegisterToolProvidersEvent::class,
    \OCA\Deck\Mcp\RegisterToolsListener::class,
);
```

```php
// lib/Mcp/RegisterToolsListener.php
class RegisterToolsListener implements IEventListener {
    public function handle(Event $event): void {
        if ($event instanceof \OCA\Chorus\Provider\RegisterToolProvidersEvent) {
            $event->register('deck', DeckToolProvider::class);
        }
    }
}
```

```php
// lib/Mcp/DeckToolProvider.php
class DeckToolProvider implements \OCA\Chorus\Provider\IToolProvider {
    public function __construct(private CardService $cards) {}

    public function getTools(ToolContext $context): array {
        return [new ToolDefinition(
            'create_card', 'Create a card', 'Create a card in a Deck stack.',
            ['type' => 'object', 'required' => ['stackId', 'title'], 'properties' => [
                'stackId' => ['type' => 'integer'], 'title' => ['type' => 'string'],
            ]],
        )];
    }

    public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
        $card = $this->cards->create($arguments['title'], $arguments['stackId'], 'plain', 999, $context->getUserId());
        return ToolResult::data($card->jsonSerialize());
    }
}
```

### No hard dependency

The app does not require Chorus. PHP does not autoload a class to evaluate `::class` or
`instanceof`. Without Chorus the event never fires, so the provider class never loads. For static
analysis, the app adds Chorus's `lib/Provider/` as a stub, as apps already do for classes of Files
or Talk.

### What Chorus guarantees

1. **Naming.** A tool `create_card` of app `deck` is published as `deck_create_card`. Tool names
   match `^[a-z0-9][a-z0-9_]{0,47}$`. Chorus drops invalid or duplicate names and logs a warning.
2. **App access.** Chorus lists and runs an app's tools only for users who have that app enabled
   (`IAppManager::isEnabledForUser`).
3. **Identity.** `callTool` runs in the request of the signed-in user. The app's own services
   apply that user's permissions.
4. **Required arguments.** Chorus checks that every key in the schema's `required` list is present.
   The provider checks types and values. RFC-0003 will add full JSON Schema validation.
5. **Isolation.** An exception in one provider does not affect the others. Chorus logs it and
   returns a tool error.
6. **Annotations.** Chorus maps the hints to MCP tool annotations. `openWorldHint` is always false,
   because the tools act on this Nextcloud instance only.

### Incubated providers

Until an app ships its own provider, Chorus can carry one in `lib/Providers/<App>/` and register it
with `registerBundled()`. An app's own `register()` call replaces the bundled provider. Chorus then
removes its copy in the next minor release.

## Versioning

The contract follows semantic versioning. Chorus advertises the version in the OCS capabilities
under `chorus.providerContract`. Before 1.0.0, a minor version can break the contract. Each break
needs an RFC and a CHANGELOG entry.

## Open questions

1. Should `ToolContext` also carry the grant level (read, write, delete) once per-user grants
   exist? RFC-0002 covers grants.
2. Should providers be able to publish MCP resources (for example `nc://notes/{id}`), or only tools?
3. Should the contract move into Nextcloud server as an `OCP\` interface once several apps use it?
   That needs agreement with the Nextcloud server maintainers.

## Alternatives considered

- **One repository with all tools.** Simple to start. It reproduces the maintenance problem this
  RFC exists to solve.
- **Generate tools from each app's `openapi.json`.** Needs no code in apps. The OCS endpoints are
  low-level, so the generated tools are hard for a model to use well. It stays an option as a
  fallback for apps without a provider.
- **A separate server process (Python, Go).** Needs a second deployment and its own sign-in.
  A native app reuses Nextcloud's sign-in and permission checks.
