## ADDED Requirements

### Requirement: Conversation creation tool with honest hints

The provider SHALL publish `create_conversation` with no hint and `openWorld` true.

#### Scenario: Creation tool and hints

- **WHEN** a user with the Talk app enabled lists tools
- **THEN** the list also holds `spreed_create_conversation`
- **AND** its `[readOnly, destructive, idempotent, openWorld]` hints are `[false, false, false, true]`

### Requirement: Create a group conversation

`spreed_create_conversation` SHALL take `type` `group` (the default) or `one-to-one`, and `participants`, a list of user ids. For `group` it SHALL require `name` (1 to 255 characters after trimming), take at most 50 participants, create a group conversation with the user as owner and the participants as members, with Talk's admin defaults and forced settings, and return it in the shape `spreed_list_conversations` uses. The user's own id among the participants SHALL be ignored.

#### Scenario: Create a group conversation

- **WHEN** `alice` calls `spreed_create_conversation` with name `Launch` and participants `["bob"]`
- **THEN** the result has name `Launch`, type `group` and a `token`
- **AND** `bob` sees `Launch` in `spreed_list_conversations`

### Requirement: Open a one-to-one conversation

For `one-to-one`, `spreed_create_conversation` SHALL take exactly one other user in `participants`, ignore `name`, and return the user's one-to-one conversation with that user, creating it only when there is none.

#### Scenario: Open a one-to-one conversation twice

- **WHEN** `alice` calls `spreed_create_conversation` with type `one-to-one` and participants `["bob"]` twice
- **THEN** both results have type `one-to-one` and the same `token`

### Requirement: Conversation creation follows Talk's rules

A user Talk does not let start conversations SHALL get `Not permitted: creating conversations` for a group. An unknown user id, Talk's bridge bot, or for a one-to-one a user Nextcloud's sharing rules hide from the user SHALL give `Not found: user <id>`. A one-to-one without exactly one other user SHALL give `A one-to-one conversation needs exactly one other user`. Every refusal SHALL create nothing.

#### Scenario: Unknown participant

- **WHEN** `alice` calls `spreed_create_conversation` with name `Launch` and participants `["bob", "nosuchuser"]`
- **THEN** the client gets the tool error `Not found: user nosuchuser`
- **AND** no conversation named `Launch` was created

#### Scenario: Creation restricted to a group

- **GIVEN** Talk lets only the group `admin` start conversations, and `bob` is not in it
- **WHEN** `bob` calls `spreed_create_conversation` with name `Launch`
- **THEN** the client gets the tool error `Not permitted: creating conversations`
