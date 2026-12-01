# Proposal

- Settings → Administration → Chorus lists grants per app and sets or removes them.
- The page uses an admin-only, CSRF-protected OCS API at `/ocs/v2.php/apps/chorus/api/v1/grants`.
- The API and occ share one validation, so both refuse the same input with the same message.

## Why

Grants can only be managed with occ today. Admins without shell access cannot use them.

## What Changes

- OCS controller for list, set and remove; validation moves from `lib/Command/` to `lib/Grants/`.
- Admin section and server-rendered page with a plain script; no build step.
- Package, dev mounts and smoke test cover the page's files and the API.

## Non-goals

- No user or group search picker; ids are typed, as in occ.
- No effective-grant preview per user.
- No Vue or Node build.

## Capabilities

### Modified Capabilities

- `grants`: admin API and settings page.

## Impact

New `lib/Controller/GrantsApiController.php`, `lib/Settings/`, `templates/`, `js/`, `css/`, `img/`;
`lib/Command/`, `appinfo/info.xml`, `scripts/`, `docker-compose.yml`, tests, docs.
