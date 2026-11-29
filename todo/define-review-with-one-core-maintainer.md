---
slug: define-review-with-one-core-maintainer
title: Define review with one core maintainer
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), governance note
---

## Why

GOVERNANCE.md asks two core maintainers to approve an OpenSpec change or a change to
GOVERNANCE.md, after at least 7 days. MAINTAINERS.md lists one. The rule cannot be met, so every
such change is merged outside it, as codecicada/chorus#1 was. The no-self-merge rule already says
when it starts to apply ("when Chorus has two core maintainers"); the two-approval rule does not.

## What

- Say in GOVERNANCE.md what applies while there is one core maintainer, for example: the 7-day
  window still applies, and the single core maintainer may approve alone until a second one joins.
- Keep the two-approval rule as the target, starting the day MAINTAINERS.md lists two core
  maintainers.

This is a change to GOVERNANCE.md, so it is a normal pull request under GOVERNANCE.md's own review
rule, not an OpenSpec change. It has no spec delta.

## Open questions

- Keep the 7-day window while there is one maintainer, or drop it too?
- Should a provider maintainer count as a second approver until then?
