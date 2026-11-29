# Working in this repository

Chorus is a Nextcloud app (PHP) that serves MCP tools. Read [README.md](README.md) first, then
[docs/rfcs/0001-provider-contract.md](docs/rfcs/0001-provider-contract.md).

## Rules

- **Do not change the provider contract without an RFC.** The contract is every class in
  `lib/Provider/`. Other apps depend on it.
- **One provider, one folder.** Provider code lives in `lib/Providers/<App>/` and touches nothing
  outside that folder, except one line in `lib/Listener/RegisterBundledProviders.php`.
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

From `/start-change` to `/stop-change`: explore -> propose -> apply -> open PR
-> verified green -> archive -> verify the apply -> merge when a human asks.
Artifacts follow `openspec/config.yaml`; this repository's own approval rules also bind.
<!-- openspec-steward:end -->
