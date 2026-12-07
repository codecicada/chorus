## MODIFIED Requirements

### Requirement: OAuth switch

OAuth SHALL be off unless the boolean app config `oauth_enabled` of `chorus` is true. An admin SHALL switch it on the admin page or with occ. Switching it through the admin API SHALL need a password confirmation in the last 30 minutes (Nextcloud's non-strict password confirmation): a fresh login or Basic auth with the login password counts, Basic auth with an app password does not. While it is off, every OAuth route SHALL answer HTTP 404 and the endpoint SHALL accept no Bearer token.

#### Scenario: Off by default

- **GIVEN** `oauth_enabled` was never set
- **WHEN** a client GETs `/index.php/apps/chorus/.well-known/oauth-protected-resource`
- **THEN** the response status is 404

#### Scenario: Admin switches it on

- **GIVEN** admin `root` on the admin page
- **WHEN** `root` turns OAuth on
- **THEN** `oauth_enabled` is true
- **AND** a non-admin who sends the same request gets 403

#### Scenario: Switch without a recent password confirmation

- **GIVEN** admin `root` signed in with Basic auth and an app password
- **WHEN** `root` sends `POST /ocs/v2.php/apps/chorus/api/v1/oauth` with `enabled=true`
- **THEN** the response is HTTP 403 with message `Password confirmation is required` and `oauth_enabled` is unchanged
