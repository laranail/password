# History and reuse

The archive table, what `keep` costs, and how a reused password is decided.

## The question it answers

"Has this account used this password before?" — answered by verifying the submitted password
against the account's current hash and then against each remembered hash. Hashes, not
comparisons: the archive holds bcrypt (or Argon) output, and a stored password is never
reversible.

```php
use Simtabi\Laranail\Password\Facades\Password;

Password::usedBefore($user, $submitted);              // the policy's keep
Password::usedBefore($user, $submitted, Keep::of(5)); // this many
```

## keep

`keep` is the number of **archived** passwords to check, and it is a cost, not a setting with a
free higher value. Each one is a deliberately-slow hash verification on every submitted
password: at bcrypt cost 12, roughly 250 ms apiece. A keep of 20 adds five seconds to a form
submission; the old package's unbounded keep made a keep of 500 into two minutes of CPU per
submission, reachable by anyone who can see a password form.

`Keep` therefore refuses:

| Value | Refused because |
|---|---|
| negative | `prune --keep=-1` used to reach `limit(max(0, -1))`, pluck no ids, and delete the **entire** archive for every account — exit code 0, reported as a prune |
| over 100 | see above: each remembered password is one slow verification per submission |
| `'five'` | `(int) 'five'` is 0, a *valid* keep, so a typo switched the archive off and looked deliberate |

`keep` at 0 — the default — still refuses the password currently in force. It means "archive
nothing", not "check nothing". Storing old hashes for an application that never checks them is
data held for no reason, so remembering is opt-in.

## The table

`laranail_password_history`, one row per archived hash:

| Column | |
|---|---|
| `user_type` | the account's morph class |
| `user_id` | **string(64)** — see below |
| `password` | the archived hash |
| `origin` | `chosen` or `generated` |
| `set_at` | when it was in force |
| `tenant_id` | optional, indexed |

`user_id` is a string rather than `morphs()`'s inferred type because `morphs()` picks that type
from a config value the application controls. A UUID-keyed account under the default lands in an
`unsigned bigint`, and what happens next depends on the driver: MySQL in strict mode errors,
PostgreSQL errors, and **SQLite silently coerces the UUID to its leading digits** — so two
accounts whose keys start with the same character share one history, and each reads the other's
passwords. Tests assert both tables' declared column type, and assert a stored UUID is 36
characters long.

The read index is `(user_type, user_id, created_at)`, which is exactly the shape of the "newest
N for this account" query the reuse check makes.

## Ordering

`created_at` alone is not a total order — several entries can share a timestamp to the second —
so the newest-first query breaks ties on the primary key. Without that, the keep-set a prune
computes and the set a read returns can disagree, and a prune deletes a row the reuse check was
still counting on.

## Writes

Recording a change writes the archive row and the state row in **one** transaction. Splitting
them has two silent outcomes, covered in [architecture](../architecture.md).

The archive write is idempotent on the hash, so a model event firing twice — a double-submitted
form, a retried job, an observer chain — does not consume two of the remembered slots.
Duplicates would shorten the window the reuse check covers by exactly the number of duplicates,
and nothing would report it.

## Deleting

A morph relation cannot cascade, so the `HasPassword` trait listens for the account's `deleted`
event and purges both tables. Without that, an account's archived hashes outlive the account —
and a new account reusing the key inherits them.

```php
Password::forget($user);   // both tables, one transaction
Password::prune($user);    // trim to the policy's keep
```

## Replacing the storage

`HistoryRepository` is the seam:

```php
interface HistoryRepository
{
    public function record(Authenticatable $user, HashedPassword $password, ?PasswordOrigin $origin = null): void;
    public function recent(Authenticatable $user, Keep $keep): array;
    public function prune(Authenticatable $user, Keep $keep): int;
    public function forget(Authenticatable $user): void;
}
```

Bind your own to put the archive somewhere other than Eloquent. `ReuseChecker` takes the
contract, so nothing above it changes.

---
[← Docs index](../../README.md#documentation)
