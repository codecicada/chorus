# Spec Delta

## ADDED Requirements

### Requirement: Apps can only register their own providers

`RegisterToolProvidersEvent` SHALL offer apps `register($appId, $providerClass)` and no other way to add a provider. `getProviders()` SHALL return the registrations as app id to provider class, for Chorus to read.

#### Scenario: No bundled registration on the event

- **WHEN** an app's listener receives `RegisterToolProvidersEvent`
- **THEN** the event has `register()` and `getProviders()`, and no `registerBundled()`

#### Scenario: Registrations as read by Chorus

- **GIVEN** app `deck` calls `register('deck', DeckToolProvider::class)`
- **WHEN** Chorus calls `getProviders()`
- **THEN** it returns `['deck' => DeckToolProvider::class]`

## MODIFIED Requirements

### Requirement: Bundled providers yield to the app's own provider

Chorus MAY carry a provider for an app in `lib/Providers/<App>/`, listed in its own bundled list rather than registered through `RegisterToolProvidersEvent`. When the app registers its own provider, Chorus SHALL use the app's provider. When the app registers none, Chorus SHALL use the bundled provider.

#### Scenario: The app registers after the bundled provider

- **GIVEN** Chorus bundles a provider for `deck`
- **WHEN** app `deck` registers its own provider through the event
- **THEN** Chorus uses the app's provider

#### Scenario: The app registers before the bundled provider

- **GIVEN** app `deck` registers its own provider through the event
- **WHEN** Chorus adds its bundled providers after collecting the event
- **THEN** Chorus uses the app's provider

#### Scenario: The app registers no provider

- **WHEN** Chorus bundles a provider for `files` and app `files` registers none
- **THEN** Chorus uses the bundled provider

### Requirement: Contract version

The contract SHALL carry a semantic version in `Contract::VERSION`, today `0.5.0`. Chorus SHALL advertise it in the OCS capabilities as `chorus.providerContract`. Before 1.0.0, a minor version MAY break the contract. Each break SHALL raise the version and have a CHANGELOG entry.

#### Scenario: A provider app reads the version

- **WHEN** a client reads the OCS capabilities
- **THEN** `chorus.providerContract` is `0.5.0`
