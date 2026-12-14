<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Simtabi\Laranail\Password\Facades\Password;
use Simtabi\Laranail\Password\Tests\Fixtures\UuidUser;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;

/*
|--------------------------------------------------------------------------
| Audit PH-4 — accounts whose key is not an integer
|--------------------------------------------------------------------------
|
| `$table->morphs('user')` emits an unsignedBigInteger key, so the package this replaces
| could not store history for a UUID- or ULID-keyed account. The three outcomes split by
| driver, and the SQLite one is the dangerous one:
|
|   MySQL, PostgreSQL  the insert fails outright.
|   SQLite             the insert SUCCEEDS. Column types there are advisory, so the UUID
|                      is coerced and stored truncated — and because the default test
|                      connection in this family is SQLite, the whole suite stayed green
|                      while the feature was broken for every consumer not using integer
|                      keys. Worse than a crash: two accounts whose ids begin with the
|                      same character collapse into one shared history, so one account's
|                      reuse check consults another account's passwords.
|
| These tests therefore assert on the stored VALUE, not merely that a write succeeded.
|
*/

it('stores a uuid key whole, not coerced to an integer', function (): void {
    $user = UuidUser::query()->create(['email' => 'uuid@example.test', 'password' => bcrypt('x')]);

    Password::recordChange($user, HashedPassword::of(bcrypt('previous')), PasswordOrigin::Chosen, Keep::of(5));

    $row = DB::table('laranail_password_history')->first();

    expect($row)->not->toBeNull();

    $stored = stringColumn(DB::table('laranail_password_history')->value('user_id'));

    expect($stored)->toBe(accountKey($user))
        ->and(strlen($stored))->toBe(36);
});

it('keeps two uuid accounts histories apart when their keys share a first character', function (): void {
    // The precise failure a truncating column produces. Both ids start with the same
    // character, so under `morphs()` on SQLite both rows stored the same coerced key and
    // each account's reuse check read the other's passwords.
    $first = UuidUser::query()->create([
        'id'       => 'a1111111-1111-4111-8111-111111111111',
        'email'    => 'a1@example.test',
        'password' => bcrypt('x'),
    ]);
    $second = UuidUser::query()->create([
        'id'       => 'a2222222-2222-4222-8222-222222222222',
        'email'    => 'a2@example.test',
        'password' => bcrypt('x'),
    ]);

    $onlyFirstEverUsed = TestCredentials::password('first');

    Password::recordChange($first, HashedPassword::of(bcrypt($onlyFirstEverUsed)), PasswordOrigin::Chosen, Keep::of(5));

    expect(Password::usedBefore($first, $onlyFirstEverUsed, Keep::of(5)))->toBeTrue()
        ->and(Password::usedBefore($second, $onlyFirstEverUsed, Keep::of(5)))->toBeFalse();
});

it('stores a uuid account state under the same whole key', function (): void {
    $user = UuidUser::query()->create(['email' => 'state@example.test', 'password' => bcrypt('x')]);

    Password::requireChange($user, 'security review');

    expect(Password::snapshot($user)->changeRequired())->toBeTrue()
        ->and(Password::snapshot($user)->changeRequiredReason)->toBe('security review')
        ->and(stringColumn(DB::table('laranail_password_states')->value('user_id')))->toBe(accountKey($user));
});

it('declares both morph key columns as strings', function (): void {
    // The schema itself, so a future migration that reaches for the convenient
    // `$table->morphs('user')` fails here rather than in a consumer's production database.
    foreach (['laranail_password_history', 'laranail_password_states'] as $table) {
        expect(Schema::getColumnType($table, 'user_id'))->toBe('varchar', "{$table}.user_id");
    }
});
