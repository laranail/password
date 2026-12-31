<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Rules\UnusedPassword;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Password\Domain\Exceptions\MissingPasswordSubject;

/**
 * Naming a guard must never fall back to whoever is signed in on the default one.
 */
it('does not check another guard\'s account when the named guard has no user', function (): void {
    config(['auth.guards.admin' => ['driver' => 'session', 'provider' => 'users']]);
    $web = User::query()->create([
        'name'     => 'Web',
        'email'    => 'web@example.test',
        'password' => bcrypt(TestCredentials::password()),
    ]);
    $this->actingAs($web, 'web');

    $rule = app(UnusedPassword::class)->guard('admin');

    Validator::make(['password' => TestCredentials::password('fresh')], ['password' => [$rule]])->passes();
})->throws(MissingPasswordSubject::class);

it('reads the named guard\'s user when the value is validated', function (): void {
    config(['auth.guards.admin' => ['driver' => 'session', 'provider' => 'users']]);
    $admin = User::query()->create([
        'name'     => 'Admin',
        'email'    => 'admin@example.test',
        'password' => bcrypt(TestCredentials::password()),
    ]);
    $rule = app(UnusedPassword::class)->guard('admin');
    $this->actingAs($admin, 'admin');
    auth()->shouldUse('web');

    expect(Validator::make(['password' => TestCredentials::password()], ['password' => [$rule]])->passes())->toBeFalse();
});
