# Design

## Context

The seam is `GrantResolver::effective()`. A user's grant on an app is their own grant, else the
highest of their groups, else the app's default, else `GrantResolver::FALLBACK`, which is `read`
in code. The admin page and `occ chorus:grant:list` print the same constant.

Who reaches Chorus at all is Nextcloud's app enablement: `occ app:enable chorus --groups ...` or
the apps page. Enabled for a small group, the fixed fallback hardly matters. Enabled for
everyone, it gives every user `read` on every app with a provider, and on every app a later
Chorus release adds, before an admin has looked at it.

## Decision

1. **The fallback is a setting**, the app config key `fallback_grant` (string), read by
   `GrantResolver` through a small `FallbackGrant` service. Unset means `read`, as today, so an
   upgrade changes no effective grant ("Effective grant", "Fallback grant").
2. **Only `none` or `read`.** A global `write` or `delete` would hand destructive tools for every
   app, including future ones, to every user. An admin who wants that per app sets the app's
   default grant, which already exists. Anything else is refused with
   `The fallback must be none or read` by every entry point.
3. **Three entry points, one validation**, as for grants: `occ chorus:grant:fallback [<level>]`
   (no argument prints it), `GET` and `POST /ocs/v2.php/apps/chorus/api/v1/fallback` on
   `GrantsApiController` (admin only, CSRF as the other grant routes), and a select on the
   settings page ("Fallback grant").
4. **A `security-model` capability** collects the guarantees that today live in several specs
   and in `AGENTS.md`: Nextcloud's app enablement decides who reaches Chorus; tools act as the
   user and grants only narrow; credentials; and what opening Chorus to more users needs. Each
   requirement is one an existing check or a new smoke check covers.

New pieces, each with the scenario that needs it:

- `lib/Grants/FallbackGrant.php` ("Fallback grant", "Fallback none").
- `lib/Command/GrantFallback.php` ("Set the fallback with occ").
- `GrantsApiController::fallback()` and `setFallback()` ("Set the fallback through the API").
- The settings page select ("Fallback on the settings page").

## Consequences

- No migration and no new table. The fallback is one app config value.
- With `none`, a new provider in a Chorus upgrade stays hidden until an admin grants it, which is
  the safe default for an instance open to everyone. The README says so.
- Nextcloud caches app config for three seconds per web server, so an `occ` change reaches the
  web within seconds; the page and the API take effect at once.

## Alternatives

- **A per-app default for every app.** Rejected as the only tool: it must be repeated for each
  app, and an app added later starts at `read` again.
- **Change the built-in fallback to `none`.** Rejected: upgrades would hide every tool of an
  existing install until an admin acts.
- **Allow `write` or `delete` as the fallback.** Rejected, see decision 2.
