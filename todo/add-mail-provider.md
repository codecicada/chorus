---
slug: add-mail-provider
title: Read mail and draft replies
created: 2026-12-23
source: claude/dreamy-tereshkova-8096f9
---

## Why

Mail holds much of what a user wants help with. It is also the most likely source of hostile
instructions.

## What

Not one of the ten planned changes: whether to build it at all is still open.
Checked against Chorus 0.23.0 and Nextcloud 34.0.6 and 35.0.3.

Decide after `add-tool-call-log`, so mail access can be capped and logged from the start.

Nextcloud's public mail API can only send. Mail 5.13.8 has internal classes for searching
(`IMailSearch`) and saving drafts (`DraftsService`), so the feature is possible. The cost is upkeep:
development code after 5.13.8 already drops two of its interfaces, `IMailManager` and
`IMailTransmission`. Go only if someone will maintain the provider across Mail releases.

If it goes ahead: search, read and create drafts only. No sending, no attachments. Mail is the most
likely source of hostile instructions, so it should also default to `none` rather than the fallback
grant, which itself needs a change to the grants spec.

## Open questions

- Go or no-go? It depends on someone maintaining the provider across Mail releases.
- How should one app default to `none` while others use the fallback grant?
