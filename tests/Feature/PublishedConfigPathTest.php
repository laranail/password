<?php

declare(strict_types=1);

use Illuminate\Support\ServiceProvider;
use Simtabi\Laranail\Password\Providers\PasswordServiceProvider;

/*
|--------------------------------------------------------------------------
| Audit PH-1 — the published config file must load under the key the code reads
|--------------------------------------------------------------------------
|
| This is the guard for the worst defect in the packages this one replaces, and the
| reason it is first in the suite. laranail/password-history published its config to
| config/laranail-password-history.php — flat — which Laravel loads under the key
| `laranail-password-history`, while every read in the package asked for
| `laranail.password-history`. So the published file was INERT: `keep`,
| `on_store_error` and both migration guards had never once been overridable, and
| nothing reported it, because `config()` answers with the inline default rather than
| raising.
|
| Nothing else in a test suite can see this. The package's own defaults are merged under
| the correct key by mergeConfigFrom, so every behavioural test passes whatever the
| publish target says. The bug lives entirely in the path, which is why the path is what
| is asserted.
|
*/

it('publishes the config to the exact file Laravel loads as laranail.password', function (): void {
    $paths = ServiceProvider::pathsToPublish(
        PasswordServiceProvider::class,
        'laranail::password-config',
    );

    expect($paths)->toHaveCount(1)
        ->and(array_values($paths)[0])->toBe(config_path('laranail/password.php'));
});

it('reads its own merged defaults back at that key', function (): void {
    // Non-vacuity: proves the key the provider merged into is the key the package reads,
    // not merely that a path string matches. A nested publish path with a flat merge key
    // would pass the assertion above and fail this one.
    expect(config('laranail.password.policy.minimum_score'))->toBeInt()
        ->and(config('laranail.password.history.table'))->toBe('laranail_password_history')
        ->and(config('laranail.password.state.table'))->toBe('laranail_password_states');
});

it('leaves nothing at the flat key the broken publish path would have created', function (): void {
    // The negative control. Without it, an installation that happened to set BOTH keys
    // would satisfy the test above while the published file still went to the wrong place.
    expect(config('laranail-password'))->toBeNull();
});

it('publishes migrations under its own namespaced tag', function (): void {
    $paths = ServiceProvider::pathsToPublish(
        PasswordServiceProvider::class,
        'laranail::password-migrations',
    );

    expect($paths)->toHaveCount(1)
        ->and(array_values($paths)[0])->toBe(database_path('migrations'));
});
