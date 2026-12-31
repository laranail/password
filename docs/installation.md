# Installation

What `laranail/password` needs, how to resolve it, and what to publish before the first call.

## Requirements

| | |
|---|---|
| PHP | `^8.4.1 \|\| ^8.5` |
| Laravel | `^13.46` |
| Database | MySQL 8, PostgreSQL 13+, SQLite 3.35+, SQL Server 2019+ — only if you record password changes |

The strength rule, the scorer and both generators need no database at all. The archive and
the state row do, and the migrations are published rather than loaded silently, so an
application that only wants strength checking installs nothing into its schema.

## Resolving the package

laranail packages resolve through git VCS repositories rather than Packagist, so your
application's root `composer.json` needs the repository and the family exclusion:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/laranail/password" },
        { "type": "composer", "url": "https://repo.packagist.org", "exclude": ["laranail/*"] },
        { "packagist.org": false }
    ]
}
```

The last two lines are what make this hold rather than merely state it. Declaring the VCS
entry while leaving Packagist enabled means Composer merges both sources, and a stale copy
under the same name can win.

```bash
composer require laranail/password
```

The service provider is discovered through `extra.laravel.providers`; there is nothing to
register by hand. No class alias is registered for the facade — see
[validation rules](tools/validation-rules.md) for why, and how to import it.

## Publishing

```bash
php artisan vendor:publish --tag=laranail::password-config
php artisan vendor:publish --tag=laranail::password-migrations
php artisan vendor:publish --tag=laranail::password-translations
```

The config lands at `config/laranail/password.php` — nested, not flat. That nesting is
load-bearing: Laravel keys a published config file by its path, so the nested file is read as
`laranail.password.*` and a flat `config/laranail-password.php` would be read as
`laranail-password.*`. A package registering one and reading the other runs on its inline
defaults forever and reports nothing, which is a defect this package carries a test against.

Translations land in `lang/vendor/laranail/password/`, which is where Laravel's
`FileLoader::loadNamespaceOverrides()` reads them back from.

## Migrations

Two tables, both prefixed `laranail_password_`:

| Table | Holds |
|---|---|
| `laranail_password_history` | one row per archived password hash |
| `laranail_password_states` | one row per account: when its password was set, how, and whether a change is required |

Both store the account key as a **string**, not as an integer, because `$table->morphs()`
picks its key type from a config value the application controls — so a UUID-keyed account
under the default `morphs()` lands in an `unsigned bigint`, and what happens next depends on
the driver: MySQL in strict mode errors, PostgreSQL errors, and **SQLite silently coerces the
UUID to its leading digits**. Two accounts whose keys begin with the same character then share
one history. The columns are declared explicitly for that reason, and a test asserts their
declared type on both tables.

Run them:

```bash
php artisan migrate
```

Rolling back is guarded. `php artisan migrate:rollback` drops the archive, which no later
migration restores, so the package registers a migration guard that refuses the rollback
outside the environments you allow. Migrating forward is not guarded — it is the ordinary
install step, and prompting on it would train the prompt away. Both switches are in
[configuration](configuration.md).

## Supported drivers

The migrations and the repositories run against MySQL, PostgreSQL, SQLite and SQL Server. One
driver difference is visible in the code rather than hidden by it: the state repository writes
through an upsert, and the conflict target it names differs per driver, so the unique index it
relies on is created explicitly rather than inferred.

---
[← Docs index](../README.md#documentation)
