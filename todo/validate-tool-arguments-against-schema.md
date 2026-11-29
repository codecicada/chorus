---
slug: validate-tool-arguments-against-schema
title: Validate tool arguments against the schema
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), RFC gaps 9 and 13; README roadmap item 5
---

## Why

RFC-0001 pointed to an RFC-0003 for JSON Schema validation. It was never written. The
`provider-contract` requirement "Required-argument check" records what the code does: Chorus
checks only that every string key in `required` is present, so a `null` value passes, and
"Chorus SHALL NOT check types or values: the provider does". Each provider repeats the same type
checks, and a provider that forgets one gets a value of the wrong type.

The README roadmap lists input validation against the full JSON Schema of each tool.

## What

- Decide how much of JSON Schema Chorus enforces (types, `required`, `enum`, string length, nested
  objects) and whether it uses a library or a small subset written in Chorus.
- A `MODIFIED` delta of "Required-argument check" in `provider-contract`, with the error form and
  message for each kind of failure.
- A contract version bump: providers that rely on today's loose check may start refusing calls
  sooner, and a schema that was never enforced may turn out to be wrong.
- Update the Files provider so it drops checks that Chorus now does, or keeps them on purpose.
- Unit tests for a `null` required value, a wrong type, and an unknown property.

## Open questions

- Tool error or JSON-RPC `-32602` for an invalid argument? The MCP specification leans to a tool
  error so the model can correct itself.
- Does a schema that Chorus cannot parse drop the tool from `tools/list`, or skip validation?
- Should `additionalProperties` be enforced when a schema does not set it?
- Which library, if any, and does its licence fit AGPL-3.0-or-later?
