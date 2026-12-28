# Writing a provider

A provider publishes the MCP tools of one Nextcloud app. The app implements one interface,
`IToolProvider`, and keeps the code next to the services it calls. Chorus handles the protocol,
the sign-in, the tool names and the checks.

This guide shows how. The exact rules are in the
[provider contract spec](../openspec/specs/provider-contract/spec.md). The spec wins where the two
differ.

## The contract

All contract types live in the `OCA\Chorus\Provider` namespace (`lib/Provider/`), at contract
version `0.9.0`:

| Type | Role |
|---|---|
| `RegisterToolProvidersEvent` | Chorus dispatches it to collect providers. Apps call `register($appId, $providerClass)`, its only method for apps. |
| `IToolProvider` | `getTools(ToolContext): list<ToolDefinition>` and `callTool(string, array, ToolContext): ToolResult`. |
| `ToolDefinition` | Name, title, description, JSON Schema, the hints `readOnly`, `destructive`, `idempotent`, `openWorld`, `untrusted`, the result fields that may hold text written by other people, and `loggedArguments`, the arguments the user's call log may keep. `destructive` and `openWorld` default to `!readOnly`. |
| `ToolResult` | `text()`, `data()`, `list()`, `image()` or `error()`. |
| `ToolContext` | The calling user. |
| `InvalidToolArgumentException` | Thrown by a provider for a wrong argument. The client sees the message. |
| `Contract::VERSION` | The contract version. Chorus also advertises it as the OCS capability `chorus.providerContract`. |

A provider publishes tools only. The contract has no MCP resources or prompts. To expose an
object, such as a note, write a read tool for it.

## Register from your app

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
            destructive: false,
            openWorld: false,
        )];
    }

    public function callTool(string $name, array $arguments, ToolContext $context): ToolResult {
        $card = $this->cards->create($arguments['title'], $arguments['stackId'], 'plain', 999, $context->getUserId());
        return ToolResult::data($card->jsonSerialize());
    }
}
```

Chorus builds the provider from the server container, so constructor injection works. It
publishes the tool above as `deck_create_card`.

## Return a result

- `ToolResult::text('...')` for plain text.
- `ToolResult::data([...])` for an object. Clients get it as `structuredContent` and as JSON text.
- `ToolResult::list($cards)` for a list. Clients always get `{"items": [...]}`, also when the
  list is empty. Use it rather than `data()`: `data([])` gives `{}`, so a client that reads
  `items` would break on an empty list. Added in contract `0.2.0`; to support an older Chorus,
  check `Contract::VERSION` and fall back to `data()`.
- `ToolResult::image($bytes, 'image/png')` for an image the model can see. Pass the bytes of the
  file, not base64, and one of `ToolResult::IMAGE_TYPES` (PNG, JPEG, WebP, GIF); anything else
  throws `\InvalidArgumentException`. A third argument adds a caption after the image. Scale the image down first, for example with `OCP\IPreview`,
  because clients limit the size of a result. An image can hold instructions, so set
  `untrusted: ['*']` on the tool. Since contract `0.8.0`.
- `ToolResult::error('Not found: ...')` for a failure the model can act on.

## No hard dependency on Chorus

Your app does not need to require Chorus. PHP does not autoload a class to evaluate `::class` or
`instanceof`. Without Chorus the event never fires, so your provider class never loads. For
static analysis, add Chorus's `lib/Provider/` as a stub, as apps already do for classes of Files
or Talk.

## What Chorus does for you

In short (the spec has the details and the exact messages):

- **Names.** Tool names match `^[a-z0-9][a-z0-9_]{0,47}$` and are published as
  `<appId>_<name>`, which must be 64 characters at most. The app id follows Nextcloud's rule
  (`^[a-z][a-z0-9_]*[a-z0-9]$`, at most 64 characters), or Chorus ignores the provider. Invalid
  names are dropped with a warning; of a name your app lists twice, the first is kept. When two
  apps publish the same name (app `deck` tool `board_list`, app `deck_board` tool `list`), both
  tools are dropped and the warning names both apps.
- **App access.** Your tools are listed and run only for users who have your app enabled.
- **Grants.** An admin grants each user `none`, `read`, `write` or `delete` on your app; with no
  grant a user has `read`. Your hints set the level a tool needs: `readOnly` needs `read`,
  `destructive` needs `delete`, anything else needs `write`. A write tool that leaves out
  `destructive` counts as destructive and needs `delete`. A tool above the user's grant is
  not listed, and a call to it is refused as unknown before it reaches your provider. You do not
  check grants yourself, and `ToolContext` does not carry them. Since contract `0.3.0`.
- **Identity.** `callTool` runs as the signed-in user, so your services apply that user's
  permissions.
- **Argument validation.** Before your provider runs, Chorus validates the arguments against
  your input schema, using these JSON Schema keywords: `type` (one name or a list), `required`,
  `properties`, `additionalProperties`, `items`, `enum`, `minLength`, `maxLength`, `minimum`,
  `maximum`, `minItems` and `maxItems`. The first violation goes to the client as a tool error,
  for example `path must be a string`, `items[1].name must be a string` or
  `Missing required argument: text`. Other keywords (`pattern`, `format`, `oneOf`, ...) are not
  enforced: check those yourself and throw `InvalidToolArgumentException` with a message written
  for the model. A schema that gives a supported keyword the wrong shape (`"type": 5`) drops the
  tool, with a warning in the log. Arguments your schema does not list pass, unless it sets
  `additionalProperties`. Since contract `0.4.0`; keep your own checks if you support an older
  Chorus.
- **Isolation.** If your provider throws, the other providers keep working. The client gets a
  generic tool error and the details go to the Nextcloud log.
- **Annotations.** Your hints become MCP tool annotations. Set them honestly: clients use them
  to decide when to ask the user, and Chorus uses them to decide who may call the tool. A tool
  that deletes or overwrites data but sets `destructive: false` is open to users who only have
  `write`.
  Bundled providers set `destructive` when a tool deletes data, replaces data the client cannot
  restore with your own tools, or hands data to another person (a share). A change your tools
  can undo, such as a rename, a move or marking chosen items read, stays at `write`. Split a tool
  in two when one argument turns an undoable change into one that is not, as
  `news_mark_read` and `news_mark_all_read` do. Set `openWorld` when a tool makes a request
  outside the instance, or sends a message, mail or notification to other people.
  Missing hints fail closed: `destructive` and `openWorld` default to `!readOnly`, so a write
  tool that leaves them out needs `delete` and is published with `destructiveHint` and
  `openWorldHint` true, as MCP itself assumes. Set both on every write tool. Since contract
  `0.7.0`; before it, both defaulted to false.
- **Untrusted text.** Name in `untrusted` the result fields that may hold text someone other than
  the user wrote, such as `items[].message`, or `*` for a whole `text()` or `image()` result. Chorus names them
  in the description and adds a notice after each successful result, so the model treats that
  text as data, not as instructions. `structuredContent` is unchanged. An error text of a provider
  always gets a notice, since it can quote a title or a name.
- **Call log.** Chorus logs every call for the user: time, client, tool and outcome, never the
  result. Name in `loggedArguments` the arguments that say what a call was about, such as `path` or
  `cardId`, and their values are kept too, shortened, and shown to the user. Never name an argument
  that can hold content, a title, a search term, a message or a secret, such as a feed address with
  a key in it. The default is none. Each name must be a property of the input schema, or the tool is
  dropped with a warning. Since contract `0.9.0`: on an older Chorus the parameter does not exist
  and naming it makes PHP throw, so Chorus drops all your tools. If your app supports an older
  Chorus, check the version first:

  ```php
  $logged = version_compare(\OCA\Chorus\Provider\Contract::VERSION, '0.9.0', '>=')
      ? ['loggedArguments' => ['stackId']]
      : [];
  // PHP wants the unpacked array before the other named arguments.
  new ToolDefinition('create_card', 'Create a card', 'Create a card in a Deck stack.', $schema, ...$logged, destructive: false, openWorld: false);
  ```

## Incubated providers

Until an app ships its own provider, Chorus can carry one in `lib/Providers/<App>/`, listed in
`lib/Tools/BundledProviders.php`. Bundled providers do not go through `RegisterToolProvidersEvent`:
Chorus adds them after the event, for apps that registered none. When the app registers its own
provider, it replaces the bundled one, and Chorus removes its copy in the next minor release.
Since contract `0.5.0`; before, Chorus registered them on the event with `registerBundled()`.

## Changing the contract

The contract follows semantic versioning. Before 1.0.0, a minor version can break it. A change to
the contract needs an OpenSpec change and a CHANGELOG entry; see [GOVERNANCE.md](../GOVERNANCE.md).
