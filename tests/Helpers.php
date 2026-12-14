<?php

declare(strict_types=1);

use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Tests\Fixtures\UuidUser;

/*
|--------------------------------------------------------------------------
| Typed reads for values the framework hands back as mixed
|--------------------------------------------------------------------------
|
| `getKey()`, a query builder's `value()` and a `stdClass` row property are all mixed, so
| reading one inline makes every call site an unchecked cast. A cast is what the original
| defect hid behind: an integer morph column truncated a uuid to its leading digits, and
| `(string) $row->user_id` reported the truncated value as a string perfectly happily.
|
| These assert the shape before narrowing it, so a wrong type fails the test that read it
| rather than passing as a plausible string.
|
*/

/** The account's primary key, as the morph column stores it. */
function accountKey(User|UuidUser $user): string
{
    $key = $user->getKey();

    // Total, and explicit about the two shapes a primary key legitimately has. A bare
    // `(string) $key` would turn an array or an object into a notice and a plausible
    // string, which is the class of silence this whole package exists to remove.
    return match (true) {
        is_string($key) => $key,
        is_int($key)    => (string) $key,
        default         => throw new RuntimeException('Account key is neither a string nor an int.'),
    };
}

/** A single column of a single row, asserted to be a string before it is compared. */
function stringColumn(mixed $value): string
{
    expect($value)->toBeString();

    return match (true) {
        is_string($value) => $value,
        default           => throw new RuntimeException('Column value is not a string.'),
    };
}

/**
 * Assert every registered name carries the given prefix.
 *
 * Takes mixed and checks the shape, because the value comes back through `$this` inside a
 * Pest closure, where the analyser cannot see the harness's own return type — so a
 * silently-wrong shape would otherwise read as an empty set and pass.
 */
function expectEveryNameToStartWith(mixed $names, string $prefix): void
{
    expect($names)->toBeArray()->not->toBeEmpty();

    foreach ((array) $names as $name) {
        expect($name)->toBeString()->toStartWith($prefix);
    }
}
