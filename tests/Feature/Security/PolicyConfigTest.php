<?php

declare(strict_types=1);

use Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy;

/**
 * A policy setting that cannot be read must not quietly become zero, which switches the check off.
 */
function policyFromEnvironment(string $name, string $value): PasswordPolicy
{
    putenv("{$name}={$value}");

    try {
        config(['laranail.password' => require dirname(__DIR__, 3) . '/config/laranail-password.php']);
    } finally {
        putenv($name);
    }

    app()->forgetScopedInstances();

    return app(PasswordPolicy::class);
}

it('refuses a policy setting that is not a whole number', function (string $name): void {
    policyFromEnvironment($name, 'five');
})->with([
    'LARANAIL_PASSWORD_MINIMUM_SCORE',
    'LARANAIL_PASSWORD_MINIMUM_LENGTH',
    'LARANAIL_PASSWORD_KEEP',
    'LARANAIL_PASSWORD_MAXIMUM_AGE_DAYS',
])->throws(InvalidArgumentException::class);

it('reads an empty setting as the default', function (): void {
    expect(policyFromEnvironment('LARANAIL_PASSWORD_MINIMUM_SCORE', '')->minimumScore)->toBe(3)
        ->and(policyFromEnvironment('LARANAIL_PASSWORD_MINIMUM_LENGTH', '')->minimumLength)->toBe(12)
        ->and(policyFromEnvironment('LARANAIL_PASSWORD_KEEP', '')->keep->value)->toBe(0);
});

it('still reads numbers given as text', function (): void {
    expect(policyFromEnvironment('LARANAIL_PASSWORD_KEEP', '7')->keep->value)->toBe(7)
        ->and(policyFromEnvironment('LARANAIL_PASSWORD_MAXIMUM_AGE_DAYS', '90')->maximumAge?->d)->toBe(90);
});
