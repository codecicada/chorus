---
slug: cap-oauth-clients
title: Cap what an OAuth client may do
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

Grants apply per user, group and app, so every client a user connects gets the same power. A user
cannot hold one client to reading while another may delete.

## What

Third of ten planned changes. `cap-app-password-clients`, `add-tool-call-log` and
`add-unified-search` build on it.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

A user picks the most a client may do: `read`, `write` or `delete`. The effective level is the lower
of the user's grant and the cap, so a cap can only narrow access.

**Build:**

- Add a nullable `max_level` to the OAuth code and token tables. It passes from code to token and
  survives each refresh. No value means no cap, so connected clients keep working.
- `lib/Mcp/Caller.php`: a request-scoped service that `SignIn` fills with the client's kind, id, name
  and cap. `cap-app-password-clients`, `add-tool-call-log` and
  `add-unified-search` use it too.
- `GrantResolver::effective()` applies the cap. It is the only place levels are resolved, so
  listing and calling tools both follow.
- A level choice on the consent page, preselected to `read`, and an editable level in personal
  settings.

**Main risk:** `Caller` must be the same instance everywhere in a request, and empty at the start of
the next. A missed cap would fail open, so test it over HTTP in `scripts/smoke.sh`, not only in units.

**Done when:** a client capped at `read` neither lists nor runs `files_write` for a user with
`delete`, including after a token refresh.

## Open questions

- One level per client, or one per app? Recommended: one per client. Add per-app caps only if someone
  needs them.
