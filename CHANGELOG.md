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
