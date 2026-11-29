# Tasks

## 1. Specs

- [ ] 1.1 Check every requirement in `specs/provider-contract/spec.md` against `lib/Provider/`, `lib/Tools/ToolRegistry.php`, `lib/Capabilities.php` and their tests; verify with `openspec validate adopt-openspec-for-contract --strict`
  - tdd: no — describes existing behaviour; no code changes
  - Acceptance: each requirement names behaviour the code has today; each disagreement with RFC-0001 is listed for the PR
- [ ] 1.2 Check every requirement in `specs/files-provider/spec.md` against `lib/Providers/Files/FilesToolProvider.php` and its tests; verify with the same validate command
  - tdd: no — describes existing behaviour; no code changes
  - Acceptance: tool names, hints, limits and error texts match the code character for character
- [ ] 1.3 Check every requirement in `specs/mcp-endpoint/spec.md` against `lib/Controller/McpController.php`, `lib/Mcp/McpServer.php`, `tests/Unit/Mcp/` and `scripts/smoke.sh`; verify with the same validate command
  - tdd: no — describes existing behaviour; no code changes
  - Acceptance: status codes, JSON-RPC codes and messages match the code; behaviour no test covers is listed for the PR

## 2. Governance and contributor docs

- [ ] 2.1 Rewrite the RFC rules in `GOVERNANCE.md` as OpenSpec rules (scope: provider contract, MCP endpoint, provider tools, security model; 7 days, two core maintainers, no objection; GOVERNANCE.md changes under the same review; bug fixes and docs need a normal PR); verify with `grep -n -i rfc GOVERNANCE.md` printing nothing
  - tdd: no — documentation only
  - Acceptance: one process is described; the review rules are unchanged
- [ ] 2.2 Update `CONTRIBUTING.md`, `AGENTS.md`, `.github/pull_request_template.md` and `.github/CODEOWNERS`: outside contributors send code without OpenSpec, a maintainer writes the spec delta; verify with `grep -rn -i rfc` on those files printing nothing
  - tdd: no — documentation only
  - Acceptance: no file asks an outside contributor to write a spec or an RFC
- [ ] 2.3 Move the provider guide from RFC-0001 to `docs/writing-a-provider.md`, delete `docs/rfcs/`, and point `README.md` at the guide and the specs; verify with `test ! -e docs/rfcs` and every Markdown link in `README.md`, `CONTRIBUTING.md` and `AGENTS.md` resolving to a file
  - tdd: no — documentation only
  - Acceptance: no link points at `docs/rfcs/`
- [ ] 2.4 Update the comments in `lib/Provider/Contract.php` and `lib/Mcp/McpServer.php` that name `docs/rfcs/` and RFC-0002; verify with `git diff -- lib` showing comment lines only and `./scripts/dev.sh composer lint` passing
  - tdd: no — comments only, no behaviour change
  - Acceptance: no PHP statement changes
- [ ] 2.5 Add a CHANGELOG entry under Unreleased for the process change; verify by reading `CHANGELOG.md`
  - tdd: no — documentation only
  - Acceptance: the entry names OpenSpec and the removal of `docs/rfcs/`

## 3. Integration

- [ ] 3.1 Run `./scripts/dev.sh composer test:unit` and confirm it passes unchanged
  - tdd: no — regression check for a docs-only change
  - Acceptance: same test count as on `main`, all passing

## Workflow follow-up

- Open the PR, listing every gap between RFC-0001 and the code.
- Archive after CI is green on the PR head, then verify `openspec/specs/` holds the three specs.
- Merge only when a human asks.
