# Configuration

Every key in `config/laranail/password.php`, what reads it, and what goes wrong when it is wrong.

The file publishes to `config/laranail/password.php` and is read as `laranail.password.*`. The
nesting is not cosmetic — see [installation](installation.md) for why a flat file would be read
at a different key and run the package on its defaults in silence.

## `policy`

| Key | Default | Read by |
|---|---|---|
| `minimum_score` | `3` | `StrongPassword`, and the generator's floor |
| `minimum_length` | `12` | `StrongPassword`, and the generator's default length |
| `keep` | `0` | `UnusedPassword`, the prune command, the history repository |
| `maximum_age_days` | `null` | `Password::changeRequired()` |

`minimum_score` is a zxcvbn score, 0 to 4. Under the bundled engine a password drawn at random
scores by **length alone** — measured 6 → 1, 8 → 2, 10 → 3, 12 → 4 — because the engine
estimates brute-force guesses from a fixed cardinality rather than from the alphabet actually
used. Three consequences follow, and the package pins them in a test:

- 12 is the first length that scores 4, which is where `minimum_length` comes from;
- 10 is the floor for a score of 3, so `Password::make()` seeding its length at 16 is what
  keeps it from throwing;
- `minimum_length: 8` with `minimum_score: 3` is a policy **no generated password can satisfy**.
  The generator throws rather than handing back something weaker, so you find out at once —
  but the combination is the configuration error, not the throw.

`keep` is bounded at 100. Each remembered password is one bcrypt verification per submitted
password, deliberately slow; at cost 12 that is roughly 250 ms apiece, so an unbounded keep
turns one form submission into minutes of CPU. A negative value is refused outright rather
than read as zero, and so is a non-numeric one — `(int) 'five'` is 0, which is a *valid* keep,
so a typo would otherwise switch the archive off and look deliberate.

The same holds for `minimum_score`, `minimum_length` and `maximum_age_days`: unset or empty means the default, and anything else that is not a whole number throws when the policy is built. A config file published by 0.1.0 still casts with `(int)`; copy the new lines over.

`maximum_age_days` is `null`, meaning passwords do not expire. Forced rotation on a schedule
is not current guidance (NIST SP 800-63B), so the capability ships available and unused. An
account whose `set_at` is unknown is treated as **not** stale: refusing a legacy or backfilled
account entry on the strength of a missing row is worse than letting an old password stand one
more sign-in.

## `user_inputs`

```php
'user_inputs' => ['laravel'],
```

Strings the scorer always penalises, on top of whatever a rule passes through `->against()`.
Put your product and company names here.

One limitation is worth stating plainly, because `->against()` reads as though it does more:
**this engine penalises only an exact match**. Measured against `bjeavons/zxcvbn-php` 1.4.2 with
`dana.okonjo@example.test` as a user input, that exact string drops from 4 to 0 while
`danaokonjo2026`, `Dana.Okonjo!` and `Okonjo.Dana.1994` all stay at 4. The engine does not
tokenise the inputs it is given. A test pins that, so if a future release starts tokenising,
this paragraph goes red rather than quietly outliving the engine it describes.

## `connection`

```php
'connection' => null,
```

`null` uses the application's default connection. Name one to put the archive and state on a
separate database.

## `history.table` and `state.table`

```php
'history' => ['table' => 'laranail_password_history'],
'state'   => ['table' => 'laranail_password_states'],
```

Read once, while the provider boots, and handed to the models. Changing one after the
migrations have run renames nothing — publish and edit the migration too.

## `guard`

```php
'guard' => [
    'rollback' => [
        'guarded' => true,
        'allowed' => env('LARANAIL_PASSWORD_ROLLBACK_ALLOWED', false),
        // 'environments' => ['production', 'staging'],
    ],
    'migrate' => [
        'guarded' => false,
        'allowed' => env('LARANAIL_PASSWORD_MIGRATE_ALLOWED', false),
    ],
],
```

The shape matters: the toolkit's `MigrationGuard::fromConfig()` reads `environments`, `guarded`
and `allowed` **beneath an operation key**. A flat `'guard' => ['rollback' => true]` parses, looks
like a setting, and does nothing at all — the guard never reads a boolean there. The package
this replaces shipped exactly that.

A rollback drops the archive. Nothing in a later migration restores it, and the reuse rule goes
quiet rather than erroring, so the loss is invisible until someone reuses an old password.

## `meter`

```php
'meter' => [
    'enabled'    => false,
    'path'       => 'laranail/password/meter',
    'middleware' => ['web'],
    'throttle'   => '20,1',
],
```

Off by default. It is an unauthenticated endpoint that receives passwords, so a package that
registered one for every application installing it for the validation rules would be adding an
attack surface nobody asked for.

`throttle` is appended **after** your `middleware` list rather than being part of it, so
configuring the list cannot remove the rate limit. An unthrottled meter is an oracle: it scores
candidate passwords against the victim's own policy, for free, as fast as the network allows.

Full detail: [strength meter](tools/strength-meter.md).

## Caching

Every value is `var_export`-serializable, so `php artisan config:cache` works. Keep it that way
— a closure in a config file throws `LogicException: Your configuration files are not
serializable`, in production, at boot.


## Tenancy

| Key | Default | What it does |
|---|---|---|
| `tenancy.resolver` | `NullTenantResolver::class` | Which resolver stamps the tenant onto a row |
| `tenancy.user_column` | `tenant_id` | The column `ColumnTenantResolver` reads |

The resolver is built by the container, so your own may take constructor dependencies.
`ColumnTenantResolver` is the exception the provider pairs with its column, because a class
name in config carries no constructor arguments with it.

`ColumnTenantResolver` reads the column off **the account being written about**, not off the
current request. An administrator resetting somebody else's password therefore stamps that
person's tenant rather than their own — which is what makes a later per-tenant purge correct.

## Passphrase vocabulary

| Key | Default | What it does |
|---|---|---|
| `word_list` | `null` | A newline-delimited file to draw passphrase words from |

Null uses the bundled EFF large wordlist (7,776 words, about 12.9 bits each; see
[credits](credits.md)). A list under 1,024 distinct words is refused rather than
quietly producing weaker passphrases, and every entropy figure reported is computed from the
list actually loaded.

For one chain rather than the whole application, pass a list to the builder:

```php
Password::passphrase()->wordList(WordList::fromFile($path))->words(5)->generate();
```

## Storage connection

| Key | Default | What it does |
|---|---|---|
| `connection` | `null` (the application default) | The connection both tables live on |

One key covers three things that must agree: the migrations create the tables there, the
models read and write there, and the recorder opens its transaction there. They have to be
one setting — a model resolving the default while the transaction ran elsewhere would make
the two-table write non-atomic and look for rows in a database that never held them.

---
[← Docs index](../README.md#documentation)
