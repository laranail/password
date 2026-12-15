# Use your own storage

Implement the contract and bind it; the shipped models and migrations become code you simply
do not run.

## The two contracts

They are separate on purpose. An application that only wants its archive elsewhere binds
`HistoryRepository` and leaves the forced-change flags on Eloquent.

```php
use Simtabi\Laranail\Password\Domain\Contracts\HistoryRepository;
use Simtabi\Laranail\Password\Domain\Contracts\StateRepository;

// In a service provider's register():
$this->app->scoped(HistoryRepository::class, RedisHistoryRepository::class);
$this->app->scoped(StateRepository::class, RedisStateRepository::class);
```

`scoped`, not `singleton`: a repository may resolve a tenant, and nothing derived from a
request or a tenant may outlive one under Octane or a queue worker.

Bind before the package's own provider boots, or use `scoped` in your own provider — the
package registers with `scopedIf`, so a binding that already exists wins and nothing needs
unbinding.

## What the contract has to honour

```php
interface HistoryRepository
{
    public function record(Authenticatable $user, HashedPassword $password, Keep $keep, PasswordOrigin $origin): void;

    /** @return list<HashedPassword> */
    public function recent(Authenticatable $user, Keep $keep): array;

    public function prune(Authenticatable $user, Keep $keep): int;

    /** @return list<CarbonImmutable> */
    public function changedAt(Authenticatable $user, Keep $keep): array;

    public function forget(Authenticatable $user): void;
}
```

Three obligations are not visible in the signatures, and all three are security properties:

- **`recent()` returns newest first, and at most `$keep`.** The reuse check verifies the
  candidate against every hash it is handed, so a store returning more than `$keep` widens the
  policy the application configured and one returning them out of order prunes the wrong rows.
- **`record()` prunes in the same call.** Otherwise an archive grows without bound, and every
  reuse check pays for it — each entry is one password verification at the application's own
  cost factor.
- **`forget()` removes everything for that account.** It answers an erasure request, so a store
  that soft-deletes has not implemented it.

`changedAt()` returns when each remembered password stopped being current, which is the
archive read as a timeline. Return `[]` rather than throwing if the store cannot answer.

## Failures

Throw. The reuse rule catches it and turns it into either a refusal or a reported
degradation, as `on_store_error` says — see
[history and reuse](../tools/history-and-reuse.md#when-the-archive-cannot-be-read). Returning
an empty array from `recent()` to signal a failure is the one thing not to do: it is
indistinguishable from "this account has used nothing before", so the change is accepted and
no reuse check ran.

## Transactions

`PasswordChangeRecorder` wraps `record()` and `passwordChanged()` in one transaction on the
connection named by `connection`. A store that writes somewhere that connection does not reach
— Redis, an HTTP API — is outside that transaction, so decide what a half-written change means
before binding one: the archive row without the state row leaves the account's timeline wrong,
and the reverse leaves a password re-usable.

---

[← Docs index](../../README.md#documentation)
