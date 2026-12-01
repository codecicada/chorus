# Proposal

- `RegisterToolProvidersEvent` loses `registerBundled()` and the `bundled` flag: apps only `register()`.
- Chorus adds its bundled providers inside `ToolRegistry`, under the apps' registrations.
- Provider contract 0.5.0, since a public method of the contract class goes.

## Why

The contract class exposed a method the contract did not describe, open to any app's listener
(`todo/specify-bundled-registration.md`).

## What Changes

- Event: `register()` and `getProviders()` (app id to class) only.
- `lib/Tools/BundledProviders.php` replaces the `RegisterBundledProviders` listener.
- `Contract::VERSION` 0.5.0, CHANGELOG, guide, AGENTS.md.

## Non-goals

- No change to which provider wins: the app's own still replaces the bundled one.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `provider-contract`: bundled providers leave the event; contract version 0.5.0.

## Impact

`lib/Provider/RegisterToolProvidersEvent.php`, `lib/Tools/ToolRegistry.php`, new
`lib/Tools/BundledProviders.php`, removed `lib/Listener/RegisterBundledProviders.php`,
`lib/AppInfo/Application.php`, `lib/Provider/Contract.php`, tests, docs.
