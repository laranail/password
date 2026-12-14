<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Facades\Password;
use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy;
use Simtabi\Laranail\Password\Tenancy\ColumnTenantResolver;
use Simtabi\Laranail\Password\Tenancy\CallbackTenantResolver;
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordSnapshot;

function account(string $email = 'state@example.test'): User
{
    return User::query()->create(['name' => 'A', 'email' => $email, 'password' => bcrypt('current')]);
}

it('returns an empty snapshot for an account with no row, never null', function (): void {
    // The three-state reading this package exists to retire: true, false, and "the column
    // is not there". Every accessor answers bool, not ?bool.
    $snapshot = Password::snapshot(account());

    expect($snapshot)->toBeInstanceOf(PasswordSnapshot::class)
        ->and($snapshot->known())->toBeFalse()
        ->and($snapshot->chosen())->toBeFalse()
        ->and($snapshot->changeRequired())->toBeFalse()
        ->and($snapshot->setAt)->toBeNull();
});

it('keeps exactly one row per account however many times it is written', function (): void {
    $user = account();

    // Every write is an upsert against the unique index, not a read-then-write. Ten writes
    // in the same second is what a double-submitted form produces, and a check-then-insert
    // has a window in which the other request inserts.
    for ($i = 0; $i < 10; $i++) {
        Password::requireChange($user, "pass {$i}");
        Password::recordChange($user, null, PasswordOrigin::Chosen, Keep::none());
    }

    expect(DB::table('laranail_password_states')->count())->toBe(1);
});

it('clears an outstanding change requirement as part of recording the change', function (): void {
    $user = account();

    Password::requireChange($user, 'quarterly review');
    expect(Password::snapshot($user)->changeRequired())->toBeTrue();

    Password::recordChange($user, HashedPassword::of(bcrypt('old')), PasswordOrigin::Chosen, Keep::of(3));

    // Not a second call. A change that recorded the new password and left the flag standing
    // would send the account holder back to the screen they just finished, every time.
    expect(Password::snapshot($user)->changeRequired())->toBeFalse()
        ->and(Password::snapshot($user)->changeRequiredReason)->toBeNull();
});

it('stores the reason, rather than announcing it and discarding it', function (): void {
    $user = account();

    Password::requireChange($user, 'compromised in the 2026-12 incident');

    expect(Password::snapshot($user)->changeRequiredReason)->toBe('compromised in the 2026-12 incident');
});

it('records how the current password came to be', function (): void {
    $user = account();

    Password::recordChange($user, null, PasswordOrigin::Generated, Keep::none());
    expect(Password::snapshot($user)->chosen())->toBeFalse()
        ->and(Password::snapshot($user)->origin)->toBe(PasswordOrigin::Generated);

    Password::recordChange($user, null, PasswordOrigin::Chosen, Keep::none());
    expect(Password::snapshot($user)->chosen())->toBeTrue();
});

it('treats an unknown set_at as not stale, rather than locking the account out', function (): void {
    // The right direction to fail. A legacy or backfilled account has no recorded date,
    // and refusing it entry on the strength of a missing row is worse than letting an old
    // password stand one more sign-in.
    // usePolicy(), not an instance() rebind: the manager is resolved once per request and
    // already holds its policy, so rebinding the container leaves it untouched.
    //
    // This test passed VACUOUSLY before that was fixed — it asserts false, which is also
    // what the default no-expiry policy returns, so it agreed with itself while expiry was
    // not configured at all. Its companion below is the non-vacuity control that caught it.
    Password::usePolicy(new PasswordPolicy(maximumAge: new DateInterval('P1D')));

    expect(Password::changeRequired(account()))->toBeFalse();
});

it('requires a change once the password is past the policy maximum age', function (): void {
    // The positive control for the test above: without it, a policy that never expired
    // anything would satisfy that assertion while the expiry feature did nothing at all.
    $user = account();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-01-01 12:00:00'));
    Password::recordChange($user, null, PasswordOrigin::Chosen, Keep::none());

    Password::usePolicy(new PasswordPolicy(maximumAge: new DateInterval('P30D')));

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-01-20 12:00:00'));
    expect(Password::changeRequired($user->refreshPasswordSnapshot()))->toBeFalse();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-15 12:00:00'));
    expect(Password::changeRequired($user->refreshPasswordSnapshot()))->toBeTrue();

    CarbonImmutable::setTestNow();
});

it('memoises the snapshot on the model instance', function (): void {
    $user = account();
    Password::requireChange($user, 'once');

    DB::enableQueryLog();

    // Three facts, one row, one query. The trait this replaces re-queried per accessor, so
    // a list of fifty accounts asking all three made 150 queries instead of 50.
    $user->passwordSnapshot();
    $user->passwordSetAt();
    $user->hasChosenPassword();

    expect(DB::getQueryLog())->toHaveCount(1);

    DB::disableQueryLog();
});

it('drops both tables rows when the account is deleted', function (): void {
    $user = account();

    Password::recordChange($user, HashedPassword::of(bcrypt('old')), PasswordOrigin::Chosen, Keep::of(5));

    expect(DB::table('laranail_password_history')->count())->toBe(1)
        ->and(DB::table('laranail_password_states')->count())->toBe(1);

    // Morphs cannot cascade, so without the trait's own listener an account's archived
    // hashes outlive the account — and a new account reusing the key inherits them.
    $user->delete();

    expect(DB::table('laranail_password_history')->count())->toBe(0)
        ->and(DB::table('laranail_password_states')->count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| The archive as a timeline
|--------------------------------------------------------------------------
|
| "You last changed your password on …" and the dates a reviewer needs, answered from the
| same rows the reuse check reads — without the archive becoming readable as a list of
| passwords. Added because `laranail/authkit` consumed this and the merge had dropped it:
| a capability ships in or before the change that depends on it.
|
*/

it('reports when each remembered password was replaced, newest first', function (): void {
    $user = account('timeline@example.test');

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-01-01 09:00:00'));
    Password::recordChange($user, HashedPassword::of(bcrypt('first')), PasswordOrigin::Chosen, Keep::of(5));

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-01 09:00:00'));
    Password::recordChange($user, HashedPassword::of(bcrypt('second')), PasswordOrigin::Chosen, Keep::of(5));

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-03-01 09:00:00'));
    Password::recordChange($user, HashedPassword::of(bcrypt('third')), PasswordOrigin::Chosen, Keep::of(5));

    $times = Password::changedAt($user, Keep::of(5));

    expect($times)->toHaveCount(3)
        ->and($times[0]->toDateString())->toBe('2026-03-01')
        ->and($times[1]->toDateString())->toBe('2026-02-01')
        ->and($times[2]->toDateString())->toBe('2026-01-01');

    CarbonImmutable::setTestNow();
});

it('returns dates and nothing else', function (): void {
    // The assertion that matters: a timeline that leaked a hash would be a worse version
    // of the archive it reads. Every entry is a date object, so there is nothing else to leak.
    $user = account('dates@example.test');

    Password::recordChange($user, HashedPassword::of(bcrypt('previous')), PasswordOrigin::Chosen, Keep::of(5));

    expect(Password::changedAt($user, Keep::of(5)))->each->toBeInstanceOf(CarbonImmutable::class);
});

it('bounds the timeline by keep, as every other archive read is bounded', function (): void {
    $user = account('bounded@example.test');

    for ($i = 0; $i < 6; $i++) {
        Password::recordChange($user, HashedPassword::of(bcrypt('pass-' . $i)), PasswordOrigin::Chosen, Keep::of(50));
    }

    expect(Password::changedAt($user, Keep::of(2)))->toHaveCount(2)
        ->and(Password::changedAt($user, Keep::none()))->toBe([]);
});

it('reads the archive, not the state row', function (): void {
    // An account with a state row and no archive has no timeline: nothing has been
    // replaced yet. Reading set_at here instead would report the CURRENT password's date
    // as though it were a past change — plausibly, and one change too early.
    $user = account('nothing@example.test');

    Password::recordChange($user, null, PasswordOrigin::Chosen, Keep::of(5));

    expect(Password::snapshot($user)->known())->toBeTrue()
        ->and(Password::changedAt($user, Keep::of(5)))->toBe([]);
});

it('is reachable from the model', function (): void {
    $user = account('trait@example.test');

    Password::recordChange($user, HashedPassword::of(bcrypt('previous')), PasswordOrigin::Chosen, Keep::of(5));

    expect($user->passwordChangedAt(Keep::of(5)))->toHaveCount(1);
});

/*
|--------------------------------------------------------------------------
| Tenancy stamps the subject's tenant, not the requester's
|--------------------------------------------------------------------------
|
| The tenant on a history row is metadata about whose account changed. Reading it from
| ambient request context stamps whoever was signed in, which is wrong for every
| administrative reset -- the case tenancy exists to keep separate.
|
| The resolver is a container binding, so each test binds it before the repositories are
| first resolved. Binding it afterwards would not reach them: they are scoped, they take
| the resolver in their constructors, and a rebind leaves the built instance alone. That
| is the same vacuity that made an earlier expiry test agree with itself.
|
*/

it('stamps the subject tenant when an administrator resets another account', function (): void {
    app()->scoped(TenantResolver::class, fn (): TenantResolver => new ColumnTenantResolver);

    $subject = account('subject@example.test');
    $subject->forceFill(['tenant_id' => 'tenant-b'])->save();

    // Nobody is signed in as the subject; this is an administrative reset.
    Password::recordChange($subject, HashedPassword::of(bcrypt('previous')), PasswordOrigin::Chosen, Keep::of(5));

    expect(stringColumn(DB::table('laranail_password_history')->value('tenant_id')))->toBe('tenant-b')
        ->and(stringColumn(DB::table('laranail_password_states')->value('tenant_id')))->toBe('tenant-b');
});

it('treats a missing or blank tenant column as no tenant', function (): void {
    // Degrades to single-tenant rather than throwing: an install that never adopted
    // tenancy has no such column, and a password change must not depend on one.
    app()->scoped(TenantResolver::class, fn (): TenantResolver => new ColumnTenantResolver('no_such_column'));

    $user = account('untenanted@example.test');

    Password::recordChange($user, HashedPassword::of(bcrypt('previous')), PasswordOrigin::Chosen, Keep::of(5));

    expect(DB::table('laranail_password_history')->value('tenant_id'))->toBeNull();
});

it('hands the subject to a closure resolver too', function (): void {
    $seen = [];

    // `function () use (&$seen)`, not `fn () =>`: an arrow function auto-captures by VALUE,
    // so a nested `use (&$seen)` would bind a reference to the arrow function's own copy
    // and every write would land there. The test then reads an empty array and reports the
    // resolver was never called, which is not what happened.
    app()->scoped(TenantResolver::class, function () use (&$seen): TenantResolver {
        return new CallbackTenantResolver(function (?Authenticatable $subject) use (&$seen): string {
            $seen[] = $subject?->getAuthIdentifier();

            return 'tenant-c';
        });
    });

    $user = account('closure@example.test');

    Password::recordChange($user, HashedPassword::of(bcrypt('previous')), PasswordOrigin::Chosen, Keep::of(5));

    expect($seen)->not->toBe([])
        ->and($seen[0])->toBe($user->getAuthIdentifier())
        ->and(stringColumn(DB::table('laranail_password_history')->value('tenant_id')))->toBe('tenant-c');
});
