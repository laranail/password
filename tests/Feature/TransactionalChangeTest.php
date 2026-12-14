<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\Contracts\StateRepository;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordSnapshot;
use Simtabi\Laranail\Password\Domain\Services\PasswordChangeRecorder;

/*
|--------------------------------------------------------------------------
| One password change is one transaction
|--------------------------------------------------------------------------
|
| The archive write and the state write used to run as two separate transactions, and the
| window between them has two bad outcomes that no test of either half can see:
|
|   fail after the archive   change_required_at is still set, so the account holder is
|                            told to change a password they just changed — every sign-in.
|   fail after the state     the outgoing password was never archived, so the reuse check
|                            silently stops covering it and the account can move straight
|                            back to it.
|
| Neither is a crash. Both leave the application running and answering, with its own record
| of what happened now wrong — which is why this is asserted by forcing the failure rather
| than by reading the code.
|
*/

/** A state repository that fails on write, standing in for a constraint violation or a dropped connection. */
final class ExplodingStateRepository implements StateRepository
{
    public function snapshot(Authenticatable $user): PasswordSnapshot
    {
        return PasswordSnapshot::empty();
    }

    public function passwordChanged(Authenticatable $user, PasswordOrigin $origin, ?CarbonImmutable $at = null): void
    {
        throw new RuntimeException('the state write failed');
    }

    public function requireChange(Authenticatable $user, ?string $reason = null): void {}

    public function clearChangeRequirement(Authenticatable $user): void {}

    public function forget(Authenticatable $user): void {}
}

it('rolls the archived hash back when the state write fails', function (): void {
    $user = User::query()->create(['name' => 'T', 'email' => 't@example.test', 'password' => bcrypt('current')]);

    app()->instance(StateRepository::class, new ExplodingStateRepository);
    app()->forgetInstance(PasswordChangeRecorder::class);

    expect(fn () => app(PasswordChangeRecorder::class)->record(
        $user,
        HashedPassword::of(bcrypt('outgoing')),
        PasswordOrigin::Chosen,
        Keep::of(5),
    ))->toThrow(RuntimeException::class, 'the state write failed');

    // The assertion that matters. With two transactions the archive row survives and the
    // account now has a history entry for a password change that never completed.
    expect(DB::table('laranail_password_history')->count())->toBe(0);
});

it('writes both rows when nothing fails', function (): void {
    // The non-vacuity control. Without it a recorder that wrote nothing at all would
    // satisfy the assertion above perfectly.
    $user = User::query()->create(['name' => 'O', 'email' => 'o@example.test', 'password' => bcrypt('current')]);

    app(PasswordChangeRecorder::class)->record(
        $user,
        HashedPassword::of(bcrypt('outgoing')),
        PasswordOrigin::Chosen,
        Keep::of(5),
    );

    expect(DB::table('laranail_password_history')->count())->toBe(1)
        ->and(DB::table('laranail_password_states')->count())->toBe(1);
});

it('archives one row for a hash recorded twice', function (): void {
    // A save that fires its model event twice — a double-submitted form, a retried job, an
    // observer chain — must not consume two of the remembered slots. Two rows for one hash
    // silently shortens the window the reuse check covers, by exactly the number of
    // duplicates, and nothing reports it.
    $user = User::query()->create(['name' => 'D', 'email' => 'd@example.test', 'password' => bcrypt('current')]);
    $outgoing = HashedPassword::of(bcrypt('outgoing'));

    $recorder = app(PasswordChangeRecorder::class);
    $recorder->record($user, $outgoing, PasswordOrigin::Chosen, Keep::of(5));
    $recorder->record($user, $outgoing, PasswordOrigin::Chosen, Keep::of(5));

    expect(DB::table('laranail_password_history')->count())->toBe(1);
});

it('forgets both tables in one transaction', function (): void {
    $user = User::query()->create(['name' => 'F', 'email' => 'f@example.test', 'password' => bcrypt('current')]);
    $recorder = app(PasswordChangeRecorder::class);

    $recorder->record($user, HashedPassword::of(bcrypt('outgoing')), PasswordOrigin::Chosen, Keep::of(5));
    $recorder->forget($user);

    expect(DB::table('laranail_password_history')->count())->toBe(0)
        ->and(DB::table('laranail_password_states')->count())->toBe(0);
});

it('does not archive an account first password', function (): void {
    // There is nothing to archive, and an account that never had a password cannot have
    // reused it. A null outgoing hash is a normal case, not a missing argument.
    $user = User::query()->create(['name' => 'N', 'email' => 'n@example.test', 'password' => bcrypt('first')]);

    app(PasswordChangeRecorder::class)->record($user, null, PasswordOrigin::Chosen, Keep::of(5));

    expect(DB::table('laranail_password_history')->count())->toBe(0)
        ->and(DB::table('laranail_password_states')->count())->toBe(1);
});
