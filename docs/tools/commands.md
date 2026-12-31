# Commands

Four Artisan commands, and the guards on the two that delete or affect every account.

Every name is `laranail::password.<command>`. The `::` is what makes an exact-match lookup
resolve before Symfony's `:`-splitting, and there are no short aliases — an alias of
`password:generate` would hand back precisely the collision the namespaced name exists to avoid.

## laranail::password.generate

```bash
php artisan laranail::password.generate
php artisan laranail::password.generate --length=24 --count=5 --no-symbols --no-ambiguous
php artisan laranail::password.generate --passphrase --words=6
```

Generates against the application's own policy, so what it prints is what the application's rule
accepts. If the recipe cannot meet the floor it reports the failure rather than printing a
weaker password — the same decision the generator makes, surfaced instead of swallowed.

`--count` is bounded at 1,000.

## laranail::password.check

```bash
php artisan laranail::password.check
```

Prompts for a password, prints its score and the engine's feedback. There is **no password
argument**: a password passed on the command line lands in the shell history, in the process
list, and in any shell-audit log the machine keeps. The prompt is `secret()`, so nothing is
echoed, and the password is never printed back.

## laranail::password.prune

```bash
php artisan laranail::password.prune
php artisan laranail::password.prune --keep=5
php artisan laranail::password.prune --user=9d4c... --model="App\Models\User"
php artisan laranail::password.prune --force
```

Trims each account's archive to `keep`, defaulting to the policy's. It reports how many accounts
it inspected, not just how many rows it deleted — a prune that matched nothing and a prune that
found nothing to match read identically otherwise.

Three guards, each for a defect the old command shipped:

**A negative or non-numeric `--keep` fails without deleting anything.** `--keep=-1` used to reach
a `limit(max(0, -1))`, pluck no ids, and delete the entire archive for every account, with exit
code 0 and a message saying it had pruned.

**`--keep=0` asks for confirmation.** It empties every archive it touches, which no rollback
restores. `--force` skips the prompt for a scheduled run. The confirmation fires in **every**
environment, not only production: Laravel's default `confirmToProceed` callback only prompts in
production, which is exactly backwards for a command that is run interactively on a developer
machine far more often than on a server.

**`--user` is applied by key, not by a numeric guess.** The old command gated on `is_numeric()`,
so a UUID-keyed account could not be targeted at all. It resolves against
`auth.providers.users.model` unless `--model` names another.

## laranail::password.require-change

```bash
php artisan laranail::password.require-change --user=9d4c... --reason="2026-12 incident"
php artisan laranail::password.require-change --reason="policy change"   # every account
php artisan laranail::password.require-change --user=9d4c... --clear
```

Sets or clears the change requirement, on soft-deleted accounts too. An empty `--user=` fails, here and on `prune`. Without
`--user` it affects **every** account, so it
confirms first — again in every environment — and `--force` skips the prompt.

`--reason` is stored, so the screen that tells someone to change their password can say why.

## Scheduling

```php
Schedule::command('laranail::password.prune --force')->weekly();
```

`--force` is required for a scheduled run: without it the command waits on a prompt nobody is
there to answer, and the scheduler's output goes nowhere.

---
[← Docs index](../../README.md#documentation)
