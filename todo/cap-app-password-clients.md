---
slug: cap-app-password-clients
title: Cap what an app-password client may do
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

`cap-oauth-clients` leaves out clients that sign in with an app password, which many command-line
clients use.

## What

Fourth of ten planned changes. Needs `cap-oauth-clients`.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

The same cap as in `cap-oauth-clients`, for clients that sign in with an app password.

**Build:** a table `chorus_app_clients` with token id, user id, name, last use and `max_level`.
Nextcloud has no public API to list a user's app passwords, so Chorus adds a row the first time it
sees one, using `OCP\Authentication\Token\IProvider::getToken()`.

**Rules the spec must state:**

- Never expire a row that has a cap, or the client would silently regain full access. Rows without
  a cap can expire.
- Refuse a cap change made with an app password. Otherwise a client could raise its own cap.
- Say in the settings page that this caps Chorus only. The same app password still works on WebDAV
  and Nextcloud's other APIs. OAuth tokens do not, so OAuth gives the stronger limit.

## Open questions

- How long to keep a row without a cap after its last use?
