# Design

## Context

Grants are stored by `GrantStore` and managed only through `occ chorus:grant:set|remove|list`.
Input checks live in `lib/Command/TargetedGrantCommand.php` and throw `GrantCommandException`.
Chorus has no frontend and no Node toolchain. `scripts/package.sh` ships `git archive` of
`appinfo lib LICENSE README.md CHANGELOG.md`, so anything the page needs must be in git or built
by that script. The earlier change deferred this page because "it needs a frontend build".

The seams this change extends: `GrantStore` (unchanged), Nextcloud's admin settings registry
(`<settings>` in `appinfo/info.xml`, `OCP\Settings\ISettings` and `IIconSection`), and
Nextcloud's `OCSController` with its security middleware.

## Decision

1. **Shared validation in `lib/Grants/GrantInput.php`.** `app()`, `level()` and
   `target(user, group, default)` move out of `TargetedGrantCommand` and throw
   `lib/Grants/InvalidGrantInputException`. The commands and the API call the same methods, so
   the messages are identical by construction ("Same refusals as occ" scenarios).
   `GrantCommandException` is removed; it was internal.
2. **OCS API in `lib/Controller/GrantsApiController.php`** ("Admin API" scenarios):
   `GET /api/v1/grants[?app=]`, `POST /api/v1/grants` (`app`, `level`, one of `user`, `group`,
   `default`), `DELETE /api/v1/grants` (`app`, one target). The API takes the same three target
   parameters as occ, so the "exactly one target" check and its message carry over unchanged.
   Rows have occ's JSON shape. Refusals are `OCSBadRequestException` (HTTP 400, message in
   `ocs.meta.message`).
   - *Admin only*: no `#[NoAdminRequired]`, so Nextcloud's middleware answers non-admins with 403
     before the controller runs.
   - *CSRF*: no `#[NoCSRFRequired]`. Nextcloud accepts a cookie-session request to an OCS route
     only with a valid `requesttoken` or the `OCS-APIRequest: true` header, which a cross-site
     form cannot send. The page sends both.
3. **Server-rendered page, plain script, no build** ("Settings page" scenario).
   `lib/Settings/AdminSection.php` adds a "Chorus" section; `lib/Settings/Admin.php` renders
   `templates/settings/admin.php` and loads `js/admin-settings.js` and `css/admin-settings.css`.
   The script is hand-written ES2020 with `fetch` and DOM nodes built with `textContent` (no
   `innerHTML`). Initial state (`IInitialState`) passes the API URL and the app ids with
   registered providers, from a new `ToolRegistry::appIds()`.
4. **Packaging**: `package.sh` adds `templates js css img` (`img/` holds the section icon) to
   the archive; `docker-compose.yml` mounts them read-only; `composer lint` also checks
   `templates/`. CI needs no new job.

## Consequences

- No new dependency, no Node in CI, no built files in git: the package stays a `git archive`.
- The page does not look like a Vue Nextcloud page in every detail; it uses server CSS classes.
- User and group ids are typed, as in occ. Unknown ids are refused by the shared check.
- Moving to Vue later replaces `templates/`, `js/` and `css/` only; the API stays.

## Alternatives

- **Vue + `@nextcloud/vue` + Vite.** Nextcloud's look and ready user/group pickers, but it adds
  `package.json`, a lockfile, Node in CI, and either committed bundles or a build in
  `package.sh`. Too much machinery for one table and one form; revisit when the page needs
  pickers or more screens.
- **Declarative settings (`IDeclarativeSettingsForm`).** No JS at all, but it stores flat
  key/value fields and cannot show or edit a list of grants.
- **Plain `Controller` routes with `requesttoken`.** Works, but OCS gives the standard API
  envelope and lets scripts and the smoke test call it with app passwords.
