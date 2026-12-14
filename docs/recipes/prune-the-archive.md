# Prune the archive

Trim each account's remembered passwords to the policy's `keep`, without deleting more than you meant.

## Once

```bash
php artisan laranail::password.prune
php artisan laranail::password.prune --keep=5
php artisan laranail::password.prune --user=9d4c... --model="App\Models\User"
```

It reports how many accounts it inspected as well as how many rows it removed. A prune that
matched nothing and a prune that found nothing to match read identically otherwise.

## On a schedule

```php
Schedule::command('laranail::password.prune --force')->weekly();
```

`--force` is required: without it the command waits on a confirmation nobody is there to answer.

## In code

```php
use Simtabi\Laranail\Password\Facades\Password;

Password::prune($user);
Password::prune($user, Keep::of(5));
```

## What it will refuse to do

**A negative or non-numeric `--keep` fails without deleting anything.** `--keep=-1` used to reach
a `limit(max(0, -1))`, pluck no ids, and delete the **entire** archive for every account — with
exit code 0 and a message saying it had pruned. The reuse rule then passed for every password
every account had ever used, and nothing reported it.

**`--keep=0` asks first.** It empties every archive it touches and no rollback restores it.

**`--user` matches by key, not by a numeric guess.** A UUID-keyed account could not be targeted
at all by the old command, which gated on `is_numeric()`.

## Deleting an account's history entirely

```php
Password::forget($user);
```

Both tables, one transaction. This also happens automatically when the account is deleted — a
morph relation cannot cascade, so the trait listens for `deleted` and purges. Without that, the
hashes outlive the account, and a new account reusing the key inherits them.

## Reducing keep is not pruning

Lowering `keep` in config changes how many the reuse rule **checks**. The rows stay until
something prunes them. If the point of lowering it was to hold less data, run the prune too —
and if the point was to hold less data for a legal reason, run it before saying so.

---
[← Docs index](../../README.md#documentation)
