# Contributing

Thank you for helping. This file explains how to get a change merged.

## Before you start

- For a bug or a small fix, open a pull request directly.
- For a new provider or a larger change, open an issue first. Describe what you want to build.
- You never need to write a spec. Send the code and the tests.

## Specs and OpenSpec

The behaviour that other apps and MCP clients depend on is written down as specs in
[`openspec/specs/`](openspec/specs/): the provider contract, the MCP endpoint and each provider's
tools. Chorus uses [OpenSpec](https://github.com/Fission-AI/OpenSpec) to change them.

- When your pull request changes that behaviour, a maintainer writes the OpenSpec change (the
  spec delta) and adds it to your pull request or to a follow-up. You do not need to install or
  learn OpenSpec.
- Such a pull request stays open for at least 7 days and needs the approval of at least one core
  maintainer. A core maintainer's own pull request does not have to wait. See
  [GOVERNANCE.md](GOVERNANCE.md).
- Bug fixes and documentation need no OpenSpec change.
- If you want to write the OpenSpec change yourself, you are welcome to: `openspec new change
  <name>`, then follow the rules in [`openspec/config.yaml`](openspec/config.yaml).

## Development setup

You need Docker. You do not need PHP on your machine.

```bash
docker compose up -d                 # Nextcloud on http://localhost:8080, admin / admin
./scripts/smoke.sh                   # end-to-end check of the MCP endpoint
./scripts/dev.sh composer install    # PHP tools in a container
./scripts/dev.sh composer lint
./scripts/dev.sh composer test:unit
```

### Building and testing the package

`./scripts/package.sh <tag-or-ref>` builds `build/chorus-<version>.tar.gz` with `git archive`,
taking the version from `appinfo/info.xml`. It refuses a dirty tree, and a tag that does not
match the version. `./scripts/smoke-package.sh build/chorus-<version>.tar.gz` installs that
package into a fresh Nextcloud, the way an operator would (`custom_apps/chorus`, owned by
`www-data`, directories 750, files 640, `occ app:enable chorus`), then runs the smoke test. It
uses `docker-compose.package.yml`, apart from the development setup; remove it afterwards with
`docker compose -f docker-compose.package.yml down -v`. CI runs both on every pull request.
When PHP itself crashes there, the step "Report PHP crashes" (`./scripts/crash-report.sh`) shows where.
Maintainers cut releases as described in [RELEASING.md](RELEASING.md).

## Pull requests

- Keep one change per pull request.
- Add or update tests. Unit tests live in `tests/Unit/`. The smoke test covers the HTTP endpoint.
- Use [Conventional Commits](https://www.conventionalcommits.org) for commit messages, for
  example `feat(deck): add deck_create_card`.
- Every source file starts with an SPDX header:
  `SPDX-FileCopyrightText: 2026 Chorus contributors` and
  `SPDX-License-Identifier: AGPL-3.0-or-later`.

## Writing a provider

1. Read [Writing a provider](docs/writing-a-provider.md) and the
   [provider contract spec](openspec/specs/provider-contract/spec.md).
2. Use the app's public API (`OCP\...`) where one exists. Call the app's internal classes only
   where no public API exists, and add a comment that names the class.
3. Set the tool hints honestly: `readOnly`, `destructive`, `idempotent`. Clients use them to decide
   when to ask the user.
4. Write tool descriptions for the model that reads them: what the tool does, and what each
   argument means.
5. Add yourself to MAINTAINERS.md and `.github/CODEOWNERS` for the new folder.

## Developer Certificate of Origin

Chorus uses the [Developer Certificate of Origin](https://developercertificate.org) (DCO), not a
CLA. Sign off every commit:

```bash
git commit -s -m "fix(files): reject paths with .."
```

The sign-off line says that you wrote the change, or have the right to submit it, under the
project's license.

## Code of conduct

Everyone in this project follows the [code of conduct](CODE_OF_CONDUCT.md).
