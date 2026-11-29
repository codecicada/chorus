# Contributing

Thank you for helping. This file explains how to get a change merged.

## Before you start

- For a bug or a small fix, open a pull request directly.
- For a new provider or a larger change, open an issue first. Describe what you want to build.
- For a change to the provider contract, write an RFC. See [GOVERNANCE.md](GOVERNANCE.md).

## Development setup

You need Docker. You do not need PHP on your machine.

```bash
docker compose up -d                 # Nextcloud on http://localhost:8080, admin / admin
./scripts/smoke.sh                   # end-to-end check of the MCP endpoint
./scripts/dev.sh composer install    # PHP tools in a container
./scripts/dev.sh composer lint
./scripts/dev.sh composer test:unit
```

## Pull requests

- Keep one change per pull request.
- Add or update tests. Unit tests live in `tests/Unit/`. The smoke test covers the HTTP endpoint.
- Use [Conventional Commits](https://www.conventionalcommits.org) for commit messages, for
  example `feat(deck): add deck_create_card`.
- Every source file starts with an SPDX header:
  `SPDX-FileCopyrightText: 2026 Chorus contributors` and
  `SPDX-License-Identifier: AGPL-3.0-or-later`.

## Writing a provider

1. Read [RFC-0001](docs/rfcs/0001-provider-contract.md).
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
