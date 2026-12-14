# Password state

One row per account: when its password was set, how, and whether a change is required.

```php
use Simtabi\Laranail\Password\Facades\Password;

$snapshot = Password::snapshot($user);

$snapshot->known();                  // is anything recorded at all
$snapshot->chosen();                 // chosen by the person, not generated for them
$snapshot->setAt;                    // ?CarbonImmutable
$snapshot->changeRequired();
$snapshot->changeRequiredReason;
$snapshot->olderThan(new DateInterval('P90D'));
```

## The snapshot is never null

`PasswordSnapshot::empty()` is what an account with no row gets. That replaces a `?bool` with
three readings — true, false, and "the column is not there" — which is how a missing row came to
mean "password is current" in the package this replaces.

Every accessor answers `bool`, so there is no third state for a caller to forget.

## Through the trait

```php
$user->passwordSnapshot();
$user->passwordSetAt();
$user->hasChosenPassword();
$user->passwordChangeRequired();
$user->hasUsedPassword($candidate);
$user->recordPasswordChange($outgoingHash, PasswordOrigin::Chosen);
$user->requirePasswordChange('compromised in the 2026-12 incident');
$user->clearPasswordChangeRequirement();
$user->refreshPasswordSnapshot();
```

The snapshot is memoised on the model instance. The trait this replaces re-queried on every
accessor, so a list of fifty accounts asking three questions made 150 queries instead of 50.
`refreshPasswordSnapshot()` clears the memo after a write made elsewhere.

## Forcing a change

```php
Password::requireChange($user, 'quarterly review');
Password::clearChangeRequirement($user);
```

The reason is **stored**, not just announced, so the screen that tells someone to change their
password can say why — and so can an audit of who was asked and when.

Recording a change clears the requirement **as part of the same write**, not as a second call. A
change that recorded the new password and left the flag standing would send the account holder
straight back to the screen they just finished, every time.

## Expiry

```php
Password::changeRequired($user);
```

True when the flag is set, or when the password is older than the policy's `maximum_age`. That
is `null` by default: forced rotation on a schedule is not current guidance (NIST SP 800-63B),
so the capability ships available and unused.

An account whose `set_at` is unknown is **not** stale. That is the right direction to fail: a
legacy or backfilled account has no recorded date, and refusing it entry on the strength of a
missing row is worse than letting an old password stand one more sign-in.

## One row per account, written without reading first

Every write goes through an `upsert` against a unique index on `(user_type, user_id)`. Not a
read-then-write: a double-submitted form is two requests, and a check-then-insert has a window
in which the other one inserts. Ten writes in the same second leave one row.

The unique index excludes the nullable `tenant_id` on purpose — a nullable column in a unique
index behaves differently per driver, and an account is one account whether or not it has a
tenant. `tenant_id` is written on insert and never in the update column list, so re-recording a
change does not move an account between tenants.

## Replacing the storage

`StateRepository` is the seam — `snapshot`, `passwordChanged`, `requireChange`,
`clearChangeRequirement`, `forget`. Bind your own to keep state somewhere other than Eloquent.

---
[← Docs index](../../README.md#documentation)
