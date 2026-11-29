# Changelog

All notable changes to Chorus. The format follows [Keep a Changelog](https://keepachangelog.com),
and versions follow [semantic versioning](https://semver.org).

## Unreleased

### Added

- MCP endpoint at `/index.php/apps/chorus/mcp` (Streamable HTTP, JSON responses):
  `initialize`, `ping`, `tools/list`, `tools/call`.
- Provider contract 0.1.0 (`OCA\Chorus\Provider`): `RegisterToolProvidersEvent`,
  `IToolProvider`, `ToolDefinition`, `ToolResult`, `ToolContext`, `InvalidToolArgumentException`.
- Files provider: `files_list`, `files_read`, `files_write`, `files_create_folder`,
  `files_delete`.
- OCS capability `chorus` with the endpoint, the contract version and the MCP protocol versions.
- Specs in `openspec/specs/` for the provider contract, the MCP endpoint and the Files provider.
- Provider guide in `docs/writing-a-provider.md`.
- Provider contract 0.2.0: `ToolResult::list()` always gives `{"items": [...]}`, also for an
  empty list, where `data([])` gives `{}`.

### Changed

- Provider contract 0.2.0: the public tool name `<appId>_<name>` must match
  `^[a-z0-9][a-z0-9_]*$` and be 64 characters at most; app ids follow Nextcloud's rule
  (`^[a-z][a-z0-9_]*[a-z0-9]$`, so none starts or ends with `_`); when two apps publish the same
  public name, both tools are dropped instead of keeping the first one collected.
- Files provider: `files_write` and `files_create_folder` refuse a path whose parent folder does
  not exist with `Parent folder not found: /<parent>`, and a parent that is a file with
  `Not a folder: /<parent>`. `files_create_folder` no longer creates missing parent folders.
- Changes to the provider contract, the MCP endpoint, a provider's tools or the security model
  now go through an OpenSpec change instead of an RFC. The review rules are the same. Outside
  contributors do not need to write specs.

### Removed

- `docs/rfcs/`. RFC-0001 now lives on as the specs and the provider guide.
