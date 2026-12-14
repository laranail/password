<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\ServiceProvider;
use Simtabi\Laranail\Package\Tools\Testing\NamingScope;

/*
|--------------------------------------------------------------------------
| Every public name carries the vendor and the package slug
|--------------------------------------------------------------------------
|
| These registries are flat maps the host owns, so a second package claiming the same key
| does not collide loudly — it silently REPLACES the first, and the damage surfaces far
| away as a missing view, the wrong middleware, or a command that runs someone else's
| code. `password` is about as plausible a collision as a slug gets.
|
| Read from the LIVE registries, not from the provider's source. Grepping the
| registration proves how it was written, not what the framework ended up holding, so the
| guard survives a refactor of the registration code.
|
| The route name is asserted in the meter suite instead, where the endpoint that owns it
| is switched on — asserting it here would inspect an empty set and pass having checked
| nothing.
|
*/

$scope = fn (): NamingScope => NamingScope::for('laranail/password', 'Simtabi\\Laranail\\Password\\');

it('scopes every command name', function () use ($scope): void {
    $names = $this->assertCommandNamesScoped($scope(), atLeast: 4);

    expectEveryNameToStartWith($names, 'laranail::password.');
});

it('scopes every translation namespace', function () use ($scope): void {
    $this->assertTranslationNamespacesScoped($scope(), atLeast: 1);

    expect(array_keys(Lang::getLoader()->namespaces()))->toContain('laranail/password');
});

it('scopes every publish tag', function (): void {
    // publishableGroups() returns a LIST of group names, not a keyed map — array_keys()
    // on it yields 0..n and silently matches nothing.
    $ours = array_values(array_filter(
        ServiceProvider::publishableGroups(),
        static fn (string $group): bool => str_contains($group, 'password'),
    ));

    // The exact set, not a count: a count says nothing about which tag went missing, and
    // the translations tag is registered by the toolkit's hasTranslations() rather than by
    // this provider, so it is the one most likely to disappear in a refactor nobody reads.
    sort($ours);

    expect($ours)->toBe([
        'laranail::password-config',
        'laranail::password-migrations',
        'laranail::password-translations',
    ]);
});

it('registers no bare class alias for the Password facade', function (): void {
    // `aliases` is a flat global map the application owns, and the framework's own
    // password-broker facade is already called Password. Claiming the name would shadow it
    // for every file in the application that does not import one explicitly, which is a
    // worse outcome than asking consumers to write one `use ... as ...` line.
    $manifest = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true);

    expect($manifest['extra']['laravel'])->not->toHaveKey('aliases')
        ->and($manifest['extra']['laravel']['providers'])->toBe([
            Simtabi\Laranail\Password\Providers\PasswordServiceProvider::class,
        ]);
});

it('uses the config key the nested publish path produces', function (): void {
    // Views and translations take a slash because Laravel interpolates the namespace into
    // the override path; the config key takes a dot because that is how config() reads it.
    // Both spellings name the same package, and neither is interchangeable with the other.
    expect(config('laranail.password'))->toBeArray()
        ->and(config('laranail.password'))->toHaveKeys(['policy', 'history', 'state', 'guard', 'meter']);
});
