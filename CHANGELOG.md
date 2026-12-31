# Changelog

All notable changes to `laranail/password` are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.1] - 2027-01-05

### Added

- The suite runs on MySQL and PostgreSQL, not only SQLite. The harness reads `DB_CONNECTION`
  and the usual `DB_*` variables in one place and still defaults to SQLite, CI gains an
  `engines` job covering both, and `tests/Feature/EngineLegTest.php` asserts the suite is on
  the engine it was asked for -- a leg that fell back to SQLite would report a green MySQL run
  having tested nothing MySQL does differently.
- `tests/Feature/MigrationRollbackTest.php` runs `migrate:rollback` and asserts both tables
  are dropped. Both migrations shipped a `down()` that nothing had ever run.

### Security

- The scorer accepted up to 4096 characters and every combination of substitution characters, so one unauthenticated request to the strength meter or a form using `StrongPassword` could hold a CPU for minutes (200 characters took 59 seconds). It now scores at most 100 characters and 16 substitution readings. A long password whose opening is weak, which used to pass on its full length, is now refused.
- The strength meter passed any number of `context` strings of any length to the scorer. It now takes ten, each at most 256 characters.
- With `laranail.password.connection` set, recording a change opened its transaction on the default connection, so a failed state write left the archived hash behind. The transaction now runs on the configured connection.
- An account whose identifier was a value object (a UUID or ULID class, or anything else not scalar) was stored under an empty key, so all such accounts shared one history and one forced-change flag: one person's password change could lift another's. `Stringable` identifiers are now used as they read, and a write for an account with no identifier throws `UnidentifiedAccount`. Rows already stored with an empty `user_id` are shared data: review and delete them.
- A mistyped or empty `LARANAIL_PASSWORD_MINIMUM_SCORE`, `_MINIMUM_LENGTH` or `_KEEP` was cast to 0, silently switching off the strength floor, the length floor or the history check, and a mistyped `_MAXIMUM_AGE_DAYS` disabled expiry. An empty value is now the default and anything else that is not a whole number throws. If you published the config file, replace its `(int) env(...)` lines.
- `UnusedPassword::guard('admin')` with nobody signed in on that guard checked the default guard's account instead, so the reuse rule passed or failed against the wrong history. It now throws `MissingPasswordSubject`, and reads the guard's user when the value is validated.
- Soft-deleting and restoring an account lifted a forced password change, because the soft delete dropped the state row. A soft delete now removes only the archived hashes; a force delete still removes everything. To erase a soft-deleted account's state, call `Password::forget()`.
- `--user=` with an empty value, as `--user="$ID"` gives when the variable is unset, made `password.require-change` and `password.prune` act on every account; with `--force --clear` it lifted every forced change. It now fails.
- The value `StrongPassword` and `UnusedPassword` validate is marked `#[SensitiveParameter]`, so a scorer or repository that throws does not put the plaintext password in the stack trace.
- The minimum `illuminate/*` version is now 13.46: `laravel/framework` below it carries published advisories, among them ones in validation, signed URLs and Blade attribute escaping.
- After a change of hashing algorithm with verification on, one stored hash the driver refused ended the reuse check, so with `on_store_error` set to `degrade` an older, matching password was accepted. Every entry is now compared; with no match, an entry that cannot be compared still counts as an unreadable archive.
- `password.require-change` skipped soft-deleted accounts, so one restored after an incident reset did not have to change its password. It now includes them, when setting and clearing.
- A policy set with `Password::usePolicy()` reached the manager but not `StrongPassword` or `UnusedPassword`, which went on enforcing the configured one. It now applies to both, for the rest of the request.

## [0.1.0] - 2026-12-14

### Added

Initial release. `laranail/password` replaces `laranail/password-tools` and
`laranail/password-history` with one package, so the rule that refuses a password and the
generator that produces one read the same `PasswordPolicy`. See
[docs/upgrading.md](docs/upgrading.md) for the move.

- `PasswordPolicy`, immutable, read by both the validation rules and both generators.
- `StrongPassword` and `UnusedPassword` validation rules, container-resolved, with
  `class_exists`-guarded macros onto `laranail/validation`'s `password()` builder.
- Fluent, immutable password and passphrase builders over `random_int()`, with the bundled EFF
  large wordlist (7,776 words, CC-BY).
- `PasswordScorer` contract over `bjeavons/zxcvbn-php`, with the engine's English feedback mapped
  onto 28 translatable `FeedbackKey` cases.
- Password history and state: two tables, the `HasPassword` trait, `PasswordManager`, and
  `HistoryRepository` / `StateRepository` / `TenantResolver` contracts.
- Four Artisan commands under `laranail::password.*`, with confirmation on the two that can
  affect every account.
- An opt-in strength-meter endpoint whose throttle cannot be configured away.
- A migration guard on rollback, which drops the archive.

- `HistoryRepository::changedAt()`, `PasswordManager::changedAt()` and
  `HasPassword::passwordChangedAt()` — when each remembered password was replaced, newest first,
  as dates and never hashes. Replaces the retired `PasswordHistoryTimeline`, which the merge had
  dropped while `laranail/authkit` still consumed it.
- `Tenancy\ColumnTenantResolver`, replacing the retired `UserColumnTenantResolver`: reads the
  tenant off the account's own column.

- `on_store_error` (`fail` by default) and `Domain\Policy\UnreadableHistory`: an archive that
  cannot be read refuses the change with a validation message, or degrades on request. Restored
  from the package this replaces, where it was an explicit owner decision; the merge had dropped
  both branches, so the exception escaped as a 500.

- `tenancy.resolver` and `tenancy.user_column`, restored from the package this replaces: the
  tenant resolver is selected from config again, and `ColumnTenantResolver` is given its
  column. It shipped with a constructor argument nothing could set.
- `word_list`, and `PassphraseBuilder::wordList()` for one chain: a custom passphrase
  vocabulary, per application or per call.
- `HasPassword::prunePasswordHistory()`, the one-account form of the prune command.
- `resources/data/eff-large-wordlist.LICENSE` and `docs/credits.md`, carrying the EFF
  wordlist's CC-BY 3.0 US attribution and modification notice. The merge dropped the credits
  file while the licensed list kept shipping -- and both retired packages export-ignored
  their `CREDITS.md` and `docs/` alike, so neither ever shipped attribution with the dist at
  all. The notice now sits beside the file it covers, where the archive carries it.
- `notReused(newAccount: true)` on the fluent bridge, for a registration form that has no
  account to check against.
- `guard.migrate.guarded` reads `LARANAIL_PASSWORD_MIGRATE_GUARDED`, and both guard blocks
  document their `environments` override.

### Fixed
- Both models now read `connection`. The migrations created the tables on the configured
  connection and the recorder opened its transaction there, while the models resolved the
  application default — so on any install that set the key, the first password change wrote
  to a database with no such table, and the two-table write was in no transaction at all.
- `TenantResolver::currentTenantId()` now receives the account being written about. It read
  ambient request context before, so an administrator resetting another person's password
  stamped their own tenant onto that person's row and a later tenant purge missed it.

Carried over from the two packages this replaces. Each changes observable behaviour, and
[docs/upgrading.md](docs/upgrading.md) lists what an application may have been relying on.

- A negative `keep` deleted the entire archive for every account, with exit code 0 and a message
  saying it had pruned. `Keep` refuses negative, non-numeric and over-100 values.
- `$table->morphs('user')` coerced a UUID account key to its leading digits on SQLite, so two
  accounts whose keys shared a first character shared one history. Both key columns are now
  declared as strings.
- The published config was read at a different key from the one it registered, so every value in
  it was inert and the package ran on its inline defaults.
- The rollback guard's config shape was `['rollback' => true]`, which the toolkit's guard never
  reads — rollbacks were not guarded.
- The archive write and the state write ran in two transactions.
- Both rules returned without calling `$fail` for a non-string value, which Laravel treats as
  acceptance, so `password[]=x` satisfied them.
- `UnusedPassword` resolved no subject rather than refusing, so a reuse check could silently not
  happen.
- The generator left its seeded characters in recipe order, a four-character crib on every
  password it issued, and returned its best attempt rather than throwing when it could not meet
  the score floor.
- The scorer constructed a fresh `Zxcvbn` per call and read `config()` inside its scoring method.
- `prune --user` gated on `is_numeric()`, so a UUID-keyed account could not be targeted.
- The snapshot accessors re-queried per call rather than memoising per model instance.
