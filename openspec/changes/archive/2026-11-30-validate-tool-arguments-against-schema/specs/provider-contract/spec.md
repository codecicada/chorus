## ADDED Requirements

### Requirement: Invalid input schemas are dropped

Chorus SHALL drop a tool whose input schema gives a supported keyword the wrong shape, and log a warning naming the tool, the app and the reason. Supported keywords are `type`, `required`, `properties`, `additionalProperties`, `items`, `enum`, `minLength`, `maxLength`, `minimum`, `maximum`, `minItems` and `maxItems`. Other keywords SHALL be ignored.

#### Scenario: Type is not a type name

- **GIVEN** tool `demo_echo` whose schema has the property `text` with `"type": 5`
- **WHEN** a user lists tools
- **THEN** `demo_echo` is not listed and one warning names `demo_echo` and app `demo`

#### Scenario: Required is not a list of strings

- **GIVEN** tool `demo_echo` whose schema has `"required": "text"`
- **WHEN** a user lists tools
- **THEN** `demo_echo` is not listed

#### Scenario: Unknown keyword

- **GIVEN** tool `demo_echo` whose `text` property has `"pattern": "^a"`
- **WHEN** a user calls `demo_echo` with text `b`
- **THEN** the provider is called

## MODIFIED Requirements

### Requirement: Required-argument check

Before calling a provider, Chorus SHALL validate the arguments against the tool's input schema with the supported keywords, following JSON Schema semantics. The first violation SHALL give a tool error naming the argument's path, and the provider SHALL NOT be called. Properties the schema does not list SHALL pass unless the schema sets `additionalProperties`.

#### Scenario: A required argument is missing

- **GIVEN** tool `demo_echo` requires `text`
- **WHEN** a user calls `demo_echo` with `{}`
- **THEN** the client gets the tool error `Missing required argument: text`
- **AND** the provider is not called

#### Scenario: A required argument is null

- **GIVEN** tool `demo_echo` requires `text` of type `string`
- **WHEN** a user calls `demo_echo` with `{"text": null}`
- **THEN** the client gets the tool error `text must be a string`
- **AND** the provider is not called

#### Scenario: Wrong type

- **GIVEN** tool `demo_echo` with property `text` of type `string`
- **WHEN** a user calls `demo_echo` with `{"text": 3}`
- **THEN** the client gets the tool error `text must be a string`

#### Scenario: One of several types

- **GIVEN** a property `limit` of type `["integer", "null"]`
- **WHEN** a user passes `"ten"`
- **THEN** the client gets the tool error `limit must be an integer or null`

#### Scenario: Integer given as a whole float

- **GIVEN** a property `limit` of type `integer`
- **WHEN** a user passes `5.0`
- **THEN** the provider is called

#### Scenario: Empty list as an object

- **GIVEN** a property `options` of type `object`
- **WHEN** a user passes `{}`, which PHP decodes as an empty list
- **THEN** the provider is called

#### Scenario: Nested property

- **GIVEN** a property `items` of type `array` whose `items` are objects requiring `name` of type `string`
- **WHEN** a user passes `{"items": [{"name": "a"}, {"name": 1}]}`
- **THEN** the client gets the tool error `items[1].name must be a string`

#### Scenario: Enum

- **GIVEN** a property `sort` with `"enum": ["name", "date"]`
- **WHEN** a user passes `"size"`
- **THEN** the client gets the tool error `sort must be one of: "name", "date"`

#### Scenario: String length

- **GIVEN** a property `title` with `"maxLength": 3`
- **WHEN** a user passes `"äöüß"`
- **THEN** the client gets the tool error `title must be at most 3 characters long`

#### Scenario: Number range

- **GIVEN** a property `limit` with `"minimum": 1`
- **WHEN** a user passes `0`
- **THEN** the client gets the tool error `limit must be at least 1`

#### Scenario: Item count

- **GIVEN** a property `tags` of type `array` with `"maxItems": 2`
- **WHEN** a user passes `["a", "b", "c"]`
- **THEN** the client gets the tool error `tags must have at most 2 items`

#### Scenario: Unknown argument is allowed by default

- **GIVEN** tool `demo_echo` whose schema does not set `additionalProperties`
- **WHEN** a user calls `demo_echo` with `{"text": "a", "extra": 1}`
- **THEN** the provider is called

#### Scenario: Unknown argument refused

- **GIVEN** tool `demo_echo` whose schema sets `"additionalProperties": false`
- **WHEN** a user calls `demo_echo` with `{"text": "a", "extra": 1}`
- **THEN** the client gets the tool error `Unknown argument: extra`

### Requirement: Contract version

The contract SHALL carry a semantic version in `Contract::VERSION`, today `0.4.0`. Chorus SHALL advertise it in the OCS capabilities as `chorus.providerContract`. Before 1.0.0, a minor version MAY break the contract. Each break SHALL raise the version and have a CHANGELOG entry.

#### Scenario: A provider app reads the version

- **WHEN** a client reads the OCS capabilities
- **THEN** `chorus.providerContract` is `0.4.0`
