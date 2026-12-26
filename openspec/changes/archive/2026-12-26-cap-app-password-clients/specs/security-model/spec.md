# Spec Delta

## ADDED Requirements

### Requirement: Limits on clients

A user SHALL be able to limit each client to a level, whether it signs in with OAuth or an app password. No client SHALL be able to change a limit with its own credential. The limit of an app password SHALL cover Chorus only, as the app password keeps opening WebDAV and Nextcloud's other APIs, so a Chorus token is the stronger limit.

#### Scenario: A limited app password elsewhere

- **GIVEN** `alice` limited an app password to `read` in Chorus
- **WHEN** its client uploads a file over Nextcloud's WebDAV
- **THEN** Nextcloud accepts it
