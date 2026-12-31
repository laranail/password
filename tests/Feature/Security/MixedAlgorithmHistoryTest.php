<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Hash;
use Simtabi\Laranail\Password\Facades\Password;
use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;

/**
 * After an application changes hashing algorithm, one entry the hasher refuses must not stop the
 * others from being compared.
 */
it('still finds an older match behind a hash the current driver refuses', function (): void {
    config(['hashing.bcrypt.verify' => true]);
    app()->forgetInstance('hash');
    Hash::clearResolvedInstances();
    Hash::forgetDrivers();

    $user = User::query()->create([
        'name'     => 'Mixed',
        'email'    => 'mixed@example.test',
        'password' => Hash::make(TestCredentials::password('current')),
    ]);
    $previous = TestCredentials::password('previous');

    Password::recordChange($user, HashedPassword::of(Hash::make($previous)), PasswordOrigin::Chosen, Keep::of(5));
    $this->travel(1)->minute();
    Password::recordChange($user, HashedPassword::of(password_hash(TestCredentials::password('other'), PASSWORD_ARGON2ID)), PasswordOrigin::Chosen, Keep::of(5));

    expect(Password::usedBefore($user, $previous, Keep::of(5)))->toBeTrue();
});

it('does not answer "unused" when an entry could not be compared', function (): void {
    config(['hashing.bcrypt.verify' => true]);
    Hash::forgetDrivers();

    $user = User::query()->create([
        'name'     => 'Unreadable',
        'email'    => 'unreadable@example.test',
        'password' => Hash::make(TestCredentials::password('current')),
    ]);
    Password::recordChange($user, HashedPassword::of(password_hash(TestCredentials::password('other'), PASSWORD_ARGON2ID)), PasswordOrigin::Chosen, Keep::of(5));

    expect(fn () => Password::usedBefore($user, TestCredentials::password('fresh'), Keep::of(5)))
        ->toThrow(RuntimeException::class);
});

it('still checks the archive when the current password is in an older algorithm', function (): void {
    config(['hashing.bcrypt.verify' => true]);
    Hash::forgetDrivers();

    $user = User::query()->create([
        'name'     => 'Old',
        'email'    => 'old@example.test',
        'password' => Hash::make(TestCredentials::password('current')),
    ]);
    $previous = TestCredentials::password('previous');
    Password::recordChange($user, HashedPassword::of(Hash::make($previous)), PasswordOrigin::Chosen, Keep::of(5));
    $user->password = password_hash(TestCredentials::password('legacy'), PASSWORD_ARGON2ID);

    expect(Password::usedBefore($user, $previous, Keep::of(5)))->toBeTrue();
});
