# Working in this repository

Chorus is a Nextcloud app (PHP) that serves MCP tools. Read [README.md](README.md) first, then
the specs in [openspec/specs/](openspec/specs/) and [docs/writing-a-provider.md](docs/writing-a-provider.md).

## Rules

- **Do not change specified behaviour without an OpenSpec change.** The specs cover the provider
  contract (every class in `lib/Provider/`), the MCP endpoint and each provider's tools. Other
  apps depend on them. Review rules are in [GOVERNANCE.md](GOVERNANCE.md). Bug fixes that restore
  specified behaviour and docs need no OpenSpec change.
- **Outside contributors never need OpenSpec.** When a contributor's pull request changes
  specified behaviour, a maintainer (or an agent working for one) writes the spec delta. Do not
  ask the contributor to.
- **One provider, one folder.** Provider code lives in `lib/Providers/<App>/` and touches nothing
  outside that folder, except one line in `lib/Tools/BundledProviders.php`.
- **Prefer public APIs.** Use `OCP\...` interfaces. Call another app's internal classes only where
  no public API exists, and add a comment naming the class.
- **Every source file starts with an SPDX header** (`AGPL-3.0-or-later`, "Chorus contributors").
- **Sign off commits** (`git commit -s`) and use Conventional Commits.

## Checks

```bash
./scripts/dev.sh composer install
./scripts/dev.sh composer lint
./scripts/dev.sh composer test:unit
docker compose up -d && ./scripts/smoke.sh
```

<!-- openspec-steward:begin -->

## [OpenSpec change flow](https://github.com/codecicada/openspec-steward/blob/master/docs/change-flow.md)

From `/start-change` to `/stop-change`: explore -> propose -> apply -> open PR -> verified green -> archive -> verify the apply -> merge when a human asks.
Artifacts follow `openspec/config.yaml`. This repository's own approval rules also bind;
the confirmations of generic OpenSpec skills do not.

<!-- openspec-steward:end -->
