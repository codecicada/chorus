# Design

## Context

RFC-0001 described provider contract 0.1.0 in prose and code samples. GOVERNANCE.md required an RFC
under `docs/rfcs/` for changes to the provider contract, the security model or GOVERNANCE.md
itself: open at least 7 days, two core maintainers approve, no core maintainer objects. OpenSpec
now holds the behaviour as specs, and every change is a delta against them. Running RFCs next to
OpenSpec changes would give two proposal systems that drift apart.

The code and tests were written after the RFC. Where they disagree, the code is the truth for
these specs, and the pull request lists each gap.

## Decision

1. **Specs come from the code.** `provider-contract`, `files-provider` and `mcp-endpoint` describe
   what `lib/` and `tests/` do at this commit. Behaviour the RFC states and the code does not, or
   the reverse, is listed in the pull request, not fixed here.
2. **Remove `docs/rfcs/` entirely.** A change to GOVERNANCE.md is reviewed as a pull request that
   edits GOVERNANCE.md, under the same rules (7 days, two core maintainers, no objection). The
   diff is the proposal, so a separate RFC document would only be a second format.
3. **Scope of an OpenSpec change:** the provider contract, the MCP endpoint, a provider's tools
   and the security model. The security model was in the RFC scope and stays in scope. Bug fixes
   and docs need a normal pull request.
4. **Outside contributors need no OpenSpec.** A maintainer writes the spec delta when a pull
   request changes specified behaviour. The review rules for that delta are the old RFC rules.
5. **Keep the provider guide.** The registration example and the "no hard dependency"
   explanation move from the RFC to `docs/writing-a-provider.md`. Motivation, alternatives and
   open questions stay in this design, which archive keeps.
6. **No declared inventory yet.** The specs list the Files tools and the MCP methods, but no
   `enumerates` marker is added: that needs a deriver script in this repository and a CI step.

## Consequences

- One proposal process. `openspec/specs/` is the reference for provider authors, next to the
  guide.
- Two PHP comments that pointed at `docs/rfcs/` and RFC-0002 change. No PHP code changes.
- The open questions from RFC-0001 remain open, each a future OpenSpec change:
  1. Should `ToolContext` carry the grant level (read, write, delete) once per-user grants exist?
  2. Should providers publish MCP resources (for example `nc://notes/{id}`), or only tools?
  3. Should the contract move into Nextcloud server as an `OCP\` interface once several apps use
     it? That needs agreement with the Nextcloud server maintainers.
- Nothing yet compares the tool lists in the specs with the code. A reader catches drift.

## Alternatives

- **Keep `docs/rfcs/` for GOVERNANCE.md changes.** Rejected: it keeps a second proposal format
  for one file, and the pull request that edits GOVERNANCE.md already carries the proposal.
- **Keep RFCs next to OpenSpec.** Rejected: two sources for one contract.
- **Copy RFC-0001 into specs as written.** Rejected: the RFC and the code disagree in places;
  a spec that is wrong on day one cannot anchor deltas.
- **From RFC-0001, why providers live in each app:** one repository with every app's tools
  reproduces the maintenance problem the contract solves; generating tools from each app's
  `openapi.json` gives low-level tools that are hard for a model to use, and stays a fallback for
  apps without a provider; a separate server process needs a second deployment and sign-in.
