<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Simtabi\Laranail\Password\Facades\Password;
use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Eloquent\Models\PasswordStateRecord;
use Simtabi\Laranail\Password\Eloquent\Models\PasswordHistoryEntry;

/**
 * `connection` puts both of the package's tables on a named connection.
 *
 * The key has always existed and the provider reads it to pick the connection the
 * recorder opens its transaction on. If the models do not read the same key, that
 * transaction is opened on one connection while every write goes to another -- so the
 * atomicity the recorder exists to provide is not weakened but absent, and the rows are
 * written to a database the configured connection never sees.
 *
 * Set from defineEnvironment, not from a test body: the provider reads the key once in
 * bootingPackage(), which is the ordering a real application has (config files load, then
 * providers boot). A test that set it afterwards would be asserting against a static that
 * had already been resolved, and would fail against correct code.
 */
it('puts the history and state models on the configured connection', function (): void {
    expect((new PasswordHistoryEntry)->getConnectionName())->toBe('password_store')
        ->and((new PasswordStateRecord)->getConnectionName())->toBe('password_store');
});

it('writes a change to the configured connection, where the migrations put the tables', function (): void {
    // No tables are created here: the migrations already read this same key and ran on
    // password_store. That is what made the defect total rather than subtle -- the schema
    // and the transaction both followed the setting and only the models did not, so the
    // first password change on a configured application hit a table that was not there.
    expect(DB::connection('password_store')->getSchemaBuilder()->hasTable('laranail_password_history'))->toBeTrue()
        ->and(DB::connection('testing')->getSchemaBuilder()->hasTable('laranail_password_history'))->toBeFalse();

    $user = User::query()->create([
        'name'     => 'Connection',
        'email'    => 'connection@example.test',
        'password' => bcrypt('current'),
    ]);

    Password::recordChange($user, HashedPassword::of(bcrypt('previous')), PasswordOrigin::Chosen, Keep::of(5));

    expect(DB::connection('password_store')->table('laranail_password_history')->count())->toBe(1)
        ->and(DB::connection('password_store')->table('laranail_password_states')->count())->toBe(1);
});

it('reads an account back from the configured connection', function (): void {
    $user = User::query()->create([
        'name'     => 'Readback',
        'email'    => 'readback@example.test',
        'password' => bcrypt('current'),
    ]);

    $previous = Simtabi\Laranail\Package\Tools\Testing\TestCredentials::password('previous');

    Password::recordChange($user, HashedPassword::of(bcrypt($previous)), PasswordOrigin::Chosen, Keep::of(5));

    // The reuse check and the snapshot both have to find the rows the recorder wrote. A
    // model reading the default connection would answer "never used" against a populated
    // archive, which is the shape that lets a reused password through.
    expect(Password::usedBefore($user, $previous, Keep::of(5)))->toBeTrue()
        ->and(Password::snapshot($user)->known())->toBeTrue();
});
