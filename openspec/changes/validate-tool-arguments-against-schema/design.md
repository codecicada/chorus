# Design

## Context

`ToolRegistry::callTool()` checks that every string key in the schema's `required` list is a key
of the arguments, then calls the provider. A `null` value passes, and types and values are left to
each provider. The Files provider checks `path` and `content` itself, with messages such as
`path must be a string`. `ToolRegistry::catalog()` already drops invalid tool definitions with a
warning. Those two methods are the seam the change extends.

`scripts/package.sh` ships `appinfo/` and `lib/` only. Chorus has no runtime Composer dependency.

## Decision

1. **Own validator.** `lib/Tools/SchemaValidator.php` implements a subset of JSON Schema:
   `type` (a name or a list of names: `string`, `integer`, `number`, `boolean`, `object`,
   `array`, `null`), `required`, `properties`, `additionalProperties` (boolean or schema),
   `items` (one schema), `enum`, `minLength`, `maxLength`, `minimum`, `maximum`, `minItems`,
   `maxItems`. Needed by the "Argument validation" scenarios. No library: it would need `vendor/`
   in the package, namespace prefixing against other apps' copies, and a licence check.
2. **JSON semantics on decoded PHP values.** `integer` accepts a float with no fraction (`5.0`),
   as JSON Schema does. An empty PHP array is both an empty object and an empty array, since
   `json_decode` cannot tell `{}` from `[]`. String lengths count Unicode code points.
3. **Unknown keywords are not enforced**, as in JSON Schema. The provider guide lists the subset.
4. **Malformed schemas drop the tool.** At list time, a schema whose subset keywords have the
   wrong shape (`"type": 5`, `"required": "x"`, a negative `minLength`, an empty `enum`) drops
   the tool with the warning `Ignoring tool {tool} of app {app}: invalid input schema: <reason>`,
   like an invalid tool name. Needed by the "Invalid input schema" scenarios.
5. **Errors.** The first violation wins and is a tool error, so the model can correct the call.
   Order: `required`, then `properties` in schema order, then additional properties. Paths are
   dotted, with indexes in brackets (`items[2].name`); the root is `arguments`. Messages:
   - `Missing required argument: <path>` (unchanged for top-level keys)
   - `<path> must be a string` / `an integer` / `a number` / `a boolean` / `an object` /
     `an array` / `null`; for a list, joined with `or` (`a string or null`)
   - `<path> must be one of: <JSON values, comma-separated>`
   - `<path> must be at least <n> characters long` / `at most <n> characters long`
   - `<path> must be at least <n>` / `at most <n>`
   - `<path> must have at least <n> items` / `at most <n> items`
   - `Unknown argument: <path>` when `additionalProperties` is `false`
   The type messages match the Files provider's, so its spec is unchanged.
6. **Additional properties pass** unless the schema sets `additionalProperties`.
7. **Files keeps its checks.** An incubated provider must keep working once it moves into its
   app, which may run against an older Chorus.
8. **Contract 0.4.0.** Calls that reached providers before (a `null` required value, a wrong
   type) are now refused, and a schema that was never enforced can now drop a tool.

## Consequences

- Providers can rely on the types their schema declares and drop repeated checks, if they require
  Chorus 0.4.0.
- A provider with a wrong schema finds out: its tool disappears, or its calls get refused.
- Keywords outside the subset (`oneOf`, `pattern`, `format`) are still the provider's job.

## Alternatives

- **opis/json-schema or justinrainbow/json-schema.** Rejected: packaging and prefixing cost, and
  messages that do not match the existing ones.
- **Report every violation.** Rejected: one clear message is easier for a model to act on.
- **JSON-RPC `-32602`.** Rejected: the MCP specification prefers tool errors for input the model
  can fix, and missing arguments are already tool errors.
- **Drop tools that use unsupported keywords.** Rejected: a provider using `oneOf` would lose the
  tool for a check it already does itself.
- **Refuse unknown arguments by default.** Rejected: not JSON Schema's default, and clients may
  send extra fields.
