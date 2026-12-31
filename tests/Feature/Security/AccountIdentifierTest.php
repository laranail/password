<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;
use Simtabi\Laranail\Password\Facades\Password;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\Exceptions\UnidentifiedAccount;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

/**
 * Accounts whose identifier is a value object (a UUID or ULID class) must each have their own rows,
 * never one shared row under an empty key.
 */
function accountIdentifiedBy(mixed $identifier): GenericUser
{
    return new GenericUser(['id' => $identifier, 'password' => bcrypt(TestCredentials::password())]);
}

function valueObjectId(string $value): Stringable
{
    return new class($value) implements Stringable
    {
        public function __construct(private readonly string $value) {}

        public function __toString(): string
        {
            return $this->value;
        }
    };
}

it('keeps accounts with value-object identifiers apart', function (): void {
    $ama = accountIdentifiedBy(valueObjectId('01J0000000000000000000000A'));
    $kofi = accountIdentifiedBy(valueObjectId('01J0000000000000000000000B'));
    $previous = TestCredentials::password('previous');

    Password::recordChange($ama, HashedPassword::of(bcrypt($previous)), PasswordOrigin::Chosen, Keep::of(5));
    Password::requireChange($ama);
    Password::recordChange($kofi, null);

    expect(Password::usedBefore($kofi, $previous, Keep::of(5)))->toBeFalse()
        ->and(Password::usedBefore($ama, $previous, Keep::of(5)))->toBeTrue()
        ->and(Password::snapshot($ama)->changeRequired())->toBeTrue()
        ->and(Password::snapshot($kofi)->changeRequired())->toBeFalse();
});

it('refuses to write rows for an account with no identifier', function (mixed $identifier): void {
    $account = accountIdentifiedBy($identifier);

    expect(fn () => Password::requireChange($account))->toThrow(UnidentifiedAccount::class)
        ->and(fn () => Password::recordChange($account, HashedPassword::of(bcrypt(TestCredentials::password('previous'))), PasswordOrigin::Chosen, Keep::of(5)))
        ->toThrow(UnidentifiedAccount::class)
        ->and(DB::table('laranail_password_states')->count())->toBe(0)
        ->and(DB::table('laranail_password_history')->count())->toBe(0);
})->with(['null' => [null], 'empty' => ['']]);
