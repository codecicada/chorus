## What this changes

<!-- One or two sentences. Link the issue. -->

## Checklist

- [ ] Every commit is signed off (`git commit -s`).
- [ ] Tests cover the change (`composer test:unit`, and `scripts/smoke.sh` for the HTTP endpoint).
- [ ] New files start with the SPDX header.
- [ ] Tool hints (`readOnly`, `destructive`, `idempotent`) match what each tool does.
- [ ] *For maintainers:* a change to behaviour in `openspec/specs/` carries an OpenSpec change,
  open for at least 7 days (unless a core maintainer opened it) and approved by two core
  maintainers (one, while Chorus has only one).

<!--
Does this change behaviour described in openspec/specs/ (the provider contract, the MCP endpoint
or a provider's tools)? You do not need to write a spec: a maintainer adds the OpenSpec change.
See CONTRIBUTING.md.
-->
