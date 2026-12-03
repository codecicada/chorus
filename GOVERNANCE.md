# Governance

Chorus is a community project. This file says who decides what, and how.

## Principles

- **No owner.** No company or person owns the roadmap. The `codecicada` GitHub organization hosts
  the repository. Organization owners do administration only. That role gives no extra vote.
- **No paid product on top.** Chorus will not hold back features for a hosted or commercial
  offer. Sponsors are welcome and get a mention, not a vote.
- **The contract is shared.** Other Nextcloud apps depend on the provider contract. Changes to it
  go through an OpenSpec change.

## Roles

- **Contributor:** anyone who opens an issue, a pull request or a review.
- **Provider maintainer:** owns one provider in `lib/Providers/<App>/`. Listed in
  [MAINTAINERS.md](MAINTAINERS.md) and in `.github/CODEOWNERS` for that folder.
- **Core maintainer:** owns everything outside `lib/Providers/`. Can merge any pull request.

## Decisions

- **Pull requests** need one approving review from a maintainer who is not the author. Nobody
  merges their own pull request. This rule starts to apply when Chorus has two core maintainers.
- **Provider pull requests** need a review from that provider's maintainer, or from a core
  maintainer when the provider has none.
- **OpenSpec changes** are for changes to behaviour that others depend on: the provider contract
  (`lib/Provider/`), the MCP endpoint, the tools of a provider, and the security model
  (`openspec/specs/security-model`). The behaviour is written down in
  [`openspec/specs/`](openspec/specs/). A pull request that changes it carries an OpenSpec
  change in `openspec/changes/<name>/`. A maintainer writes that change
  when the author has not; see [CONTRIBUTING.md](CONTRIBUTING.md). A pull request opened by a
  provider maintainer or a contributor stays open for at least 7 days. One opened by a core
  maintainer does not have to wait. It is accepted when two core maintainers approve and no core
  maintainer objects. The two-approval rule starts to apply when Chorus has two core maintainers.
  Until then, the one core maintainer may approve alone. A provider maintainer does not count as
  a second approver. When maintainers disagree, the core maintainers vote and the majority
  decides.
- **Bug fixes and documentation** need only a normal pull request, under the rules above. A bug
  fix restores the behaviour the specs describe, so it needs no OpenSpec change.

## Becoming a maintainer

A contributor with several merged pull requests can ask, or be asked, to become a maintainer. The
core maintainers decide by consensus. A maintainer who is inactive for 6 months moves to the
emeritus list in MAINTAINERS.md and can return on request.

## Graduation

A provider graduates when its Nextcloud app ships the provider in its own repository. Chorus then
removes its copy in the next minor release.

## Changes to this file

A pull request that changes GOVERNANCE.md needs the same review as an OpenSpec change: two core
maintainers approve and no core maintainer objects, and it stays open for at least 7 days unless
a core maintainer opened it. Until Chorus has two core maintainers, the one core maintainer may
approve alone, as for an OpenSpec change. It needs no OpenSpec change and no separate proposal
document: the pull request is the proposal.
