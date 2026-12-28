## MODIFIED Requirements

### Requirement: Retention

A daily job SHALL delete entries older than 30 days. An hourly job SHALL delete the entries beyond the limits of "Limits per client". Deleting a user SHALL delete that user's entries.

#### Scenario: Old entries

- **GIVEN** an entry that is 31 days old and one that is 29 days old
- **WHEN** the daily job runs
- **THEN** only the second is left

#### Scenario: A busy client

- **GIVEN** `alice`'s client `Laptop` has 10,005 reads, her client `Phone` has 3, and `bob`'s client has 3
- **WHEN** the hourly job runs
- **THEN** `Laptop` has its newest 10,000 reads, and the entries of the other clients are all left

#### Scenario: Deleted user

- **WHEN** an admin deletes `alice`
- **THEN** none of her entries is left

## ADDED Requirements

### Requirement: Limits per client

For each client of each user, the log SHALL keep the newest 10,000 changes, 10,000 reads and 1,000 rejected calls. A client is its kind and its reference. A change is a call whose provider was called and whose tool is not `readOnly`, a read is any other call whose provider was called, and a rejected call is one whose provider was not called. An entry stored without its kind of call SHALL count as a change.

#### Scenario: Reads do not replace changes

- **GIVEN** a client has 1 change, then 10,005 reads
- **WHEN** the hourly job runs
- **THEN** the change and the newest 10,000 reads are left

#### Scenario: Rejected calls have their own limit

- **GIVEN** a client has 1 change and 1 read, then 1,005 calls with outcome `unknown` or `refused`
- **WHEN** the hourly job runs
- **THEN** the change, the read and the newest 1,000 rejected calls are left

#### Scenario: Entries from before the kind was stored

- **GIVEN** an entry that an older version of Chorus stored
- **WHEN** Chorus is updated and the hourly job runs
- **THEN** the entry is left, and it counts as a change
