# Governance

Chorus is a community project. This file says who decides what, and how.

## Principles

- **No owner.** No company or person owns the roadmap. The `codecicada` GitHub organization hosts
  the repository. Organization owners do administration only. That role gives no extra vote.
- **No paid product on top.** Chorus will not hold back features for a hosted or commercial
  offer. Sponsors are welcome and get a mention, not a vote.
- **The contract is shared.** Other Nextcloud apps depend on the provider contract. Changes to it
  go through an RFC.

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
- **RFCs** are for changes to the provider contract, the security model or this file. Open a pull
  request that adds `docs/rfcs/NNNN-title.md`. It stays open for at least 7 days. It is accepted
  when two core maintainers approve and no core maintainer objects. When maintainers disagree,
  the core maintainers vote and the majority decides.

## Becoming a maintainer

A contributor with several merged pull requests can ask, or be asked, to become a maintainer. The
core maintainers decide by consensus. A maintainer who is inactive for 6 months moves to the
emeritus list in MAINTAINERS.md and can return on request.

## Graduation

A provider graduates when its Nextcloud app ships the provider in its own repository. Chorus then
removes its copy in the next minor release.

## Changes to this file

Changes to GOVERNANCE.md need an RFC.
