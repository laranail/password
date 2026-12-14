<?php

declare(strict_types=1);

use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Tests\Fixtures\UuidUser;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\Contracts\HistoryRepository;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Eloquent\Models\PasswordHistoryEntry;

/*
|--------------------------------------------------------------------------
| Audit PH-2 and PH-3 — the two ways `password:prune` destroyed data
|--------------------------------------------------------------------------
|
| Both were in one command, both deleted archived hashes nobody asked it to touch, and
| neither reported anything:
|
| PH-2  `--user=<uuid>` was gated on `is_numeric()`. A UUID fails that test, so the
|       whereKey filter was never applied and the command pruned EVERY account while
|       printing the one the operator had named.
| PH-3  `--keep=-1` reached the pruner, which asked the database for the newest −1 rows,
|       got an empty keep-set, and deleted the entire archive for every account.
|
*/

function archive(User|UuidUser $user, int $count): void
{
    /** @var HistoryRepository $history */
    $history = app(HistoryRepository::class);

    $key = accountKey($user);

    for ($i = 0; $i < $count; $i++) {
        $history->record(
            $user,
            HashedPassword::of(bcrypt('entry-' . $i . '-' . $key)),
            Keep::of(50),
        );
    }
}

function entriesFor(User|UuidUser $user): int
{
    return PasswordHistoryEntry::query()
        ->where('user_type', $user->getMorphClass())
        ->where('user_id', accountKey($user))
        ->count();
}

it('prunes only the account named by --user, even when its key is a uuid', function (): void {
    $target = UuidUser::query()->create(['email' => 'target@example.test', 'password' => bcrypt('x')]);
    $bystander = UuidUser::query()->create(['email' => 'bystander@example.test', 'password' => bcrypt('x')]);

    archive($target, 5);
    archive($bystander, 5);

    // --model, because the command takes the user model from the application's own auth
    // config and this fixture is a second, UUID-keyed one. That scoping is correct and is
    // asserted in its own right below.
    $this->artisan('laranail::password.prune', [
        '--user'  => $target->getKey(),
        '--keep'  => 2,
        '--model' => UuidUser::class,
    ])->assertSuccessful();

    // The bystander is the assertion. Under the is_numeric() gate the filter vanished and
    // this account lost three of its five entries to a sweep aimed at someone else.
    expect(entriesFor($target))->toBe(2)
        ->and(entriesFor($bystander))->toBe(5);
});

it('prunes only the account named by --user for an integer key too', function (): void {
    $target = User::query()->create(['name' => 'T', 'email' => 't@example.test', 'password' => bcrypt('x')]);
    $bystander = User::query()->create(['name' => 'B', 'email' => 'b@example.test', 'password' => bcrypt('x')]);

    archive($target, 4);
    archive($bystander, 4);

    $this->artisan('laranail::password.prune', ['--user' => $target->getKey(), '--keep' => 1])
        ->assertSuccessful();

    expect(entriesFor($target))->toBe(1)
        ->and(entriesFor($bystander))->toBe(4);
});

it('refuses a negative --keep instead of emptying the archive', function (): void {
    $user = User::query()->create(['name' => 'N', 'email' => 'n@example.test', 'password' => bcrypt('x')]);
    archive($user, 5);

    $this->artisan('laranail::password.prune', ['--keep' => -1])->assertFailed();

    // Not merely that it failed: that it failed WITHOUT having deleted anything first.
    expect(entriesFor($user))->toBe(5);
});

it('refuses a non-numeric --keep instead of silently using the default', function (): void {
    $user = User::query()->create(['name' => 'S', 'email' => 's@example.test', 'password' => bcrypt('x')]);
    archive($user, 5);

    $this->artisan('laranail::password.prune', ['--keep' => 'five'])->assertFailed();

    expect(entriesFor($user))->toBe(5);
});

it('needs confirmation before a keep-0 sweep empties every archive', function (): void {
    $user = User::query()->create(['name' => 'Z', 'email' => 'z@example.test', 'password' => bcrypt('x')]);
    archive($user, 3);

    $this->artisan('laranail::password.prune', ['--keep' => 0])
        ->expectsConfirmation('Are you sure you want to run this command?', 'no')
        ->assertFailed();

    expect(entriesFor($user))->toBe(3);
});

it('empties the archive on a confirmed keep-0 sweep', function (): void {
    $user = User::query()->create(['name' => 'Y', 'email' => 'y@example.test', 'password' => bcrypt('x')]);
    archive($user, 3);

    // The positive control for the test above: without it, a command that refused
    // everything would satisfy every assertion here and the confirmation would be
    // indistinguishable from a command that no longer works.
    $this->artisan('laranail::password.prune', ['--keep' => 0, '--force' => true])->assertSuccessful();

    expect(entriesFor($user))->toBe(0);
});

it('deletes nothing when an account has no archive at all', function (): void {
    $user = User::query()->create(['name' => 'E', 'email' => 'e@example.test', 'password' => bcrypt('x')]);
    $other = User::query()->create(['name' => 'O', 'email' => 'o@example.test', 'password' => bcrypt('x')]);
    archive($other, 3);

    expect(app(HistoryRepository::class)->prune($user, Keep::of(5)))->toBe(0)
        ->and(entriesFor($other))->toBe(3);
});

it('prunes only the model it was pointed at', function (): void {
    // The scoping the UUID case above had to work around, asserted directly: a sweep over
    // the application's own user model must not reach an unrelated authenticatable, even
    // when the key it was given would match one there.
    $integerKeyed = User::query()->create(['name' => 'I', 'email' => 'i@example.test', 'password' => bcrypt('x')]);
    $uuidKeyed = UuidUser::query()->create(['email' => 'u@example.test', 'password' => bcrypt('x')]);

    archive($integerKeyed, 4);
    archive($uuidKeyed, 4);

    $this->artisan('laranail::password.prune', ['--keep' => 1])->assertSuccessful();

    expect(entriesFor($integerKeyed))->toBe(1)
        ->and(entriesFor($uuidKeyed))->toBe(4);
});

it('reports the number of accounts it inspected, not just those it changed', function (): void {
    // Asserting the size of what was swept. A sweep whose query matched nothing and a
    // sweep that found nothing to prune are identical in every other output, and only one
    // of them is working — this is the estate's standing rule about a guard that must not
    // under-assert, applied to the command's own reporting.
    User::query()->create(['name' => 'A', 'email' => 'a1@example.test', 'password' => bcrypt('x')]);
    User::query()->create(['name' => 'B', 'email' => 'b1@example.test', 'password' => bcrypt('x')]);

    $this->artisan('laranail::password.prune', ['--keep' => 5])
        ->expectsOutputToContain('across 2 account(s)')
        ->assertSuccessful();
});
