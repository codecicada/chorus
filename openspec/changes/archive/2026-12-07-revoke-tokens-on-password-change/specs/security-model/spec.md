## MODIFIED Requirements

### Requirement: Credentials

Clients SHALL sign in with a Nextcloud app password or, when an admin turned OAuth on, with a Chorus access token. Chorus SHALL never receive or store a user's login password through its own routes, and its tokens SHALL work only at the MCP endpoint. A change or reset of the user's password, and disabling the user, SHALL end every Chorus token of the user.

#### Scenario: A Chorus token elsewhere

- **GIVEN** OAuth is on and a client holds a Chorus access token of `alice`
- **WHEN** it sends the token to Nextcloud's WebDAV
- **THEN** the response status is 401

#### Scenario: Password reset ends Chorus tokens

- **GIVEN** OAuth is on and a client holds Chorus tokens of `alice`
- **WHEN** an admin resets `alice`'s password
- **THEN** neither the access token nor the refresh token works
