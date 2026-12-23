## ADDED Requirements

### Requirement: Client caps narrow grants

When a request is signed in with an OAuth token that has a cap (`oauth`, "Cap on a client"), Chorus SHALL use the lower of the effective grant and the cap wherever a grant decides which tools are listed and callable. A cap SHALL NOT raise a grant. Requests signed in with an app password, or with a token without a cap, SHALL use the effective grant alone.

#### Scenario: Capped below the grant

- **GIVEN** `alice` has grant `delete` on `files` and client `Desk` is capped at `read`
- **WHEN** `Desk` lists tools and calls `files_write`
- **THEN** `files_read` is listed and `files_write` is not
- **AND** the call is refused with `Unknown tool: files_write`

#### Scenario: Capped above the grant

- **GIVEN** `alice` has grant `read` on `files` and client `Desk` is capped at `delete`
- **WHEN** `Desk` lists tools
- **THEN** `files_write` is not listed

#### Scenario: App password

- **GIVEN** `alice` has grant `delete` on `files` and client `Desk` is capped at `read`
- **WHEN** another client of `alice` lists tools with an app password
- **THEN** `files_write` is listed
