<?php

declare(strict_types=1);

use Simtabi\Laranail\Password\Rules\StrongPassword;
use Simtabi\Laranail\Password\Rules\UnusedPassword;

/**
 * The submitted password stays out of stack traces, wherever `zend.exception_ignore_args` is off.
 */
it('marks the value a rule validates as sensitive', function (string $rule): void {
    $value = (new ReflectionMethod($rule, 'validate'))->getParameters()[1];

    expect($value->getAttributes(SensitiveParameter::class))->not->toBeEmpty();
})->with([StrongPassword::class, UnusedPassword::class]);
