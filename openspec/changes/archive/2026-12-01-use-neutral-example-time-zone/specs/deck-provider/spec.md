# Spec Delta

## MODIFIED Requirements

### Requirement: Due dates are in the user's time zone

A `duedate` without an offset (a date, or a date-time without `Z` or `±hh:mm`) SHALL be read in the calling user's time zone, a date as midnight there. Every Deck tool SHALL return `duedate` as ISO 8601 with the user's offset.

#### Scenario: Date-only due date

- **GIVEN** a user whose time zone is `America/New_York`
- **WHEN** the user calls `deck_create_card` with duedate `2030-01-10`
- **THEN** the result has `duedate` `2030-01-10T00:00:00-05:00`

#### Scenario: Due date in the user's zone

- **GIVEN** a user whose time zone is `America/New_York` and a card due at `2030-01-10T17:00:00Z`
- **WHEN** the user calls `deck_list_cards`
- **THEN** the card has `duedate` `2030-01-10T12:00:00-05:00`
