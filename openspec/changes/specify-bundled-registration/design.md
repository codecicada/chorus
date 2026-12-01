# Design

## ADR 1: Bundled providers leave the public event

**Context.** `RegisterToolProvidersEvent` (contract class, `lib/Provider/`) had `register()` for
apps, `registerBundled()` marked `@internal` for Chorus's own listener, and `getProviders()`
returning `{class, bundled}`. Only Chorus called `registerBundled()`, and `ToolRegistry`, the only
reader of `getProviders()`, never used the `bundled` flag. The seam this change extends is
`ToolRegistry::registrations()`, which collects providers once per request.

**Decision.** Remove `registerBundled()` and the flag; `getProviders()` returns app id to class.
The bundled list moves from the listener `RegisterBundledProviders` to a plain class
`OCA\Chorus\Tools\BundledProviders` (outside `lib/Provider/`), which `ToolRegistry` takes in its
constructor and merges under the event's registrations: `$event->getProviders() + $bundled->all()`
(scenarios "The app registers after the bundled provider", "The app registers before the bundled
provider", "The app registers no provider", "Apps can only register their own providers").

**Consequences.** The public contract shrinks to what apps use. Removing a public method of a
contract class breaks the contract even though it was `@internal`, so the version goes to 0.5.0
(scenario "A provider app reads the version"). No app outside Chorus is known to call it. A
bundled provider's single line moves from `lib/Listener/RegisterBundledProviders.php` to
`lib/Tools/BundledProviders.php`; AGENTS.md and the guide say so.

**Alternatives.** Keep `registerBundled()` and specify it as Chorus-only: no break, but the
contract keeps a method no app should call.
