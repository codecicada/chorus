# Design

## Context

Chorus checks the provider's tool name against `^[a-z0-9][a-z0-9_]{0,47}$` and the app id against
`^[a-z0-9_]{1,64}$`, then publishes `<appId>_<name>`. Nothing checks the result:

- A public name can be 113 characters long. Many MCP clients refuse or cut tool names over 64
  characters; some model APIs cap tool names at 64.
- A public name starts with `_` when the app id does.
- App `a` with tool `b_c` and app `a_b` with tool `c` both publish `a_b_c`. Chorus keeps the first
  one it collects. Bundled providers are collected first, then app-registered ones, so the tool a
  client gets depends on registration order.

Nextcloud's `resources/app-info.xsd` (34 and 35) defines an app id as
`[a-z]+[a-z0-9_]*[a-z0-9]+`. Every app shipped with Nextcloud 35 matches it.

## Decision

1. **Public name rule.** The public name SHALL match `^[a-z0-9][a-z0-9_]*$` and be at most 64
   characters. 64 is the common client limit, so a tool Chorus lists is a tool every client can
   call. A tool that fails is dropped with a warning, like an invalid tool name today.
2. **App id rule follows Nextcloud.** The app id SHALL match `^[a-z][a-z0-9_]{0,62}[a-z0-9]$`:
   Nextcloud's pattern, with Chorus's length limit of 64 kept. An id that Nextcloud cannot
   install can never be enabled for a user, so the stricter rule loses no real app. It also
   rejects ids that start with a digit or `_` and ids that end with `_` (which would give `app__x`).
   The provider is ignored with a warning, as today.
3. **Cross-app collision drops every colliding tool.** When tools of two or more apps have the
   same public name, Chorus drops all of them and logs one warning naming the public name and the
   apps, sorted. The result does not depend on registration order. The check runs on the tools
   collected for the user, so it covers only apps that user has enabled.
4. **Duplicates within one app keep the first.** A provider controls the order of its own
   `getTools()` list, so keeping its first entry is already deterministic. The behaviour stays.
5. **Contract 0.2.0.** Providers that worked under 0.1.0 can lose tools (long names, collisions)
   or be ignored (app ids outside Nextcloud's rule). That is a break, so the minor version rises.

## Consequences

- Provider authors can count on any listed tool name being accepted by MCP clients.
- A collision is visible: both tools disappear and the log names both apps. The fix is a rename
  in one of the apps.
- A tool hidden by a collision for one user can be listed for another who lacks the other app,
  and it comes back while the other app's `getTools()` fails.
- The bundled Files provider (`files`, longest public name `files_create_folder`) is unaffected.
- A provider with an app id of 63 or 64 characters is accepted, but every tool is dropped,
  because no public name fits in 64 characters.

## Alternatives

- **Keep the first on a collision.** Rejected: which app wins depends on registration order.
- **Prefer the bundled provider, or the app's own, on a collision.** Rejected: both apps are
  legitimate owners of their prefix; picking one silently hides the other.
- **Only forbid a leading `_` in the app id.** Rejected: ids Nextcloud cannot install would still
  pass, including trailing `_`.
- **No length limit, or 128.** Rejected: clients that cap at 64 would fail on the tool, outside
  Chorus's control.
- **Shorten the provider's tool name limit instead.** Rejected: the app id length varies, so no
  fixed tool name limit keeps every public name within 64.
