# Upgrading

Moving an application off `laranail/password-tools` and `laranail/password-history`.

`laranail/password` replaces both. There is no shim and no deprecation period: the old names
are gone, by decision, so every call site moves in one change rather than working for a while
and failing later. Everything the two packages did, this one does — plus the things neither
could do alone, because neither could see the other's policy.

## The short version

```bash
composer remove laranail/password-tools laranail/password-history
composer require laranail/password
php artisan vendor:publish --tag=laranail::password-config
php artisan vendor:publish --tag=laranail::password-migrations
```

Then work through the table below, the data move, and the defects that were fixed in the
process — some of which your application may have been relying on.

## Names

| Was | Now |
|---|---|
| `Simtabi\Laranail\Password\Tools\*` | `Simtabi\Laranail\Password\*` |
| `Simtabi\Laranail\Password\History\*` | `Simtabi\Laranail\Password\*` |
| `config('laranail.password-tools.*')` | `config('laranail.password.*')` |
| `config('laranail.password-history.*')` | `config('laranail.password.*')` |
| `config/laranail/password-tools.php` | `config/laranail/password.php` |
| `laranail::password-tools.*` commands | `laranail::password.*` |
| `laranail::password-tools-config` tag | `laranail::password-config` |
| `password_histories` table | `laranail_password_history` |
| `password_states` table | `laranail_password_states` |
| `HasPasswordHistory`, `TracksPasswordState` | one trait, `HasPassword` |

## Rules are container-resolved now

This is the breaking change most likely to be missed, because the old call still parses.

```php
// Was — every dependency optional, so `new` worked.
new StrongPassword(userInputsField: ['name', 'email']);
new UnusedPassword(user: $user);

// Now — the collaborators are required, so resolve it.
app(StrongPassword::class)->against(['name', 'email']);
app(UnusedPassword::class)->for($user);
```

`UnusedPassword` no longer guesses its subject. Given neither `->for($user)` nor
`->forNewAccount()`, it checks the signed-in account; with no signed-in account either, it
throws `MissingPasswordSubject` rather than passing. A reuse rule that cannot identify whose
history to check and returns success is a check that is not happening.

## Moving the data

The table names and the account-key column type both changed, so this is a copy, not a rename.
Write it as a migration of your own:

```php
DB::table('password_histories')->orderBy('id')->chunkById(500, function ($rows): void {
    DB::table('laranail_password_history')->insert($rows->map(fn ($row): array => [
        'user_type'  => $row->user_type,
        'user_id'    => (string) $row->user_id,   // string, not int — see below
        'password'   => $row->password,
        'origin'     => 'chosen',
        'set_at'     => $row->created_at,
        'tenant_id'  => $row->tenant_id ?? null,
        'created_at' => $row->created_at,
        'updated_at' => $row->updated_at,
    ])->all());
});
```

Keep the old tables until you have checked the counts. They are the only copy of hashes the
reuse rule will stop covering if the move is wrong, and nothing errors when it is — the rule
simply goes quiet.

## Defects fixed, including ones you may be relying on

Each of these changes observable behaviour. Read them before upgrading rather than after.

**The account key is a string.** The old migration used `$table->morphs('user')`, which picks
its key type from a config value the application controls. On SQLite, a UUID-keyed account was
**silently coerced to its leading digits** — so two accounts whose keys begin with the same
character shared one history, and each one's reuse check read the other's passwords. If your
application is UUID-keyed and on SQLite, the old data is already wrong, and copying `user_id`
across as a string will not recover the ids that were truncated. Check before you trust the move.

**A negative `keep` no longer deletes everything.** `prune --keep=-1` used to reach a
`limit(max(0, -1))`, pluck no ids, and delete the entire archive for every account — exit code
0, reported as a successful prune. `Keep` refuses a negative value, and the repository refuses
to turn "no rows matched" into "delete every row".

**A non-numeric `keep` is refused.** `(int) 'five'` is 0, which is a valid keep, so a typo used
to switch the archive off and look like a deliberate setting.

**`keep` is bounded at 100.** It was unbounded, and each remembered password is one
deliberately-slow hash verification per submission.

**The rollback guard now works.** The old config had `'guard' => ['rollback' => true]`, which
parses and does nothing: the toolkit's guard reads `environments`, `guarded` and `allowed`
beneath an operation key and never reads a boolean there. If you believed rollbacks were
guarded, they were not.

**The config key is read where it is registered.** `password-tools` registered at
`laranail.password-tools` and read a different key, so every value in its published config file
was inert and the package ran on its inline defaults. If you tuned that file, your settings were
never applied — re-read them against the new defaults rather than copying them across.

**The archive and state writes are one transaction.** They used to be two.

**Non-string input fails rather than passing.** Both rules returned without calling `$fail` for
a non-string, which in Laravel means *accepted* — so `password[]=x` satisfied them outright.

**The generated password is shuffled.** The old generator seeded one character per class in
recipe order and left them there, which is a four-character crib at the front of every password
it ever issued.

**Generation throws rather than degrading.** When the recipe cannot meet the score floor, it
raises `CouldNotGeneratePassword` instead of returning its best attempt.

## Checklist

- [ ] `composer remove` both old packages, `composer require laranail/password`
- [ ] Publish and re-read the config against the new defaults — do not copy the old file
- [ ] Replace `new StrongPassword(...)` / `new UnusedPassword(...)` with `app(...)`
- [ ] Give `UnusedPassword` an explicit `->for()` or `->forNewAccount()` on every form
- [ ] Swap both old traits for `HasPassword`
- [ ] Copy the data, casting `user_id` to a string, and check the counts
- [ ] Confirm your `keep` is in range and numeric
- [ ] Re-check the rollback guard's shape against [configuration](configuration.md)
- [ ] Run your suite before deleting the old tables

---
[← Docs index](../README.md#documentation)
