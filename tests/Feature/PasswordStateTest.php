<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Simtabi\Laranail\Password\Facades\Password;
use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy;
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
