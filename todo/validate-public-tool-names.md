---
slug: validate-public-tool-names
title: Validate public tool names
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), RFC gaps 3 and 4
---

## Why

Chorus checks the provider's tool name against `^[a-z0-9][a-z0-9_]{0,47}$` and the app id
against `^[a-z0-9_]{1,64}$`, but never the public `<appId>_<name>` as a whole:

- A public name can be up to 113 characters, and it starts with `_` when the app id does.
- Two apps can produce the same public name: app `a` with tool `b_c`, and app `a_b` with tool
  `c`, both give `a_b_c`. Chorus keeps the first one it collects and logs a warning. Collection
  puts bundled providers first, then app-registered ones, so which tool a client gets depends on
  registration order.

RFC-0001 promised that tool names match the pattern and that duplicates are dropped. The
`provider-contract` spec records what the code does.

## What

- Decide the rule for public names: a length limit, a pattern, and what happens on a collision
  across apps.
- `MODIFIED` deltas of "Tool naming", "App id check" and "Duplicate tool names" in
  `provider-contract`, a contract version bump if providers can be affected, and a CHANGELOG
  entry.
- Unit tests for a cross-app collision and for an app id that starts with `_`.

## Open questions

- On a cross-app collision, drop both tools rather than keep the first? Dropping both is
  deterministic, keeping the first is not.
- Should the app id pattern match Nextcloud's own app id rules instead of Chorus's?
