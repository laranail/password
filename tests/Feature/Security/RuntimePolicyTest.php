<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy;
use Simtabi\Laranail\Password\Facades\Password;
use Simtabi\Laranail\Password\Rules\StrongPassword;

/**
 * A policy set at run time is the one the validation rules enforce.
 */
it('applies usePolicy() to the rules', function (): void {
    $candidate = bin2hex(random_bytes(10));
    $passes = fn (): bool => Validator::make(['password' => $candidate], ['password' => [app(StrongPassword::class)]])->passes();

    Password::usePolicy(new PasswordPolicy(minimumScore: 0, minimumLength: 8));
    expect($passes())->toBeTrue();

    Password::usePolicy(new PasswordPolicy(minimumScore: 0, minimumLength: 64));
    expect($passes())->toBeFalse()
        ->and(app(PasswordPolicy::class)->minimumLength)->toBe(64);
});

it('drops the run-time policy with the rest of the request', function (): void {
    Password::usePolicy(new PasswordPolicy(minimumLength: 64));
    app()->forgetScopedInstances();

    expect(app(PasswordPolicy::class)->minimumLength)->toBe(12);
});
