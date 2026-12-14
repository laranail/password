<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| What a consumer gets before configuring anything
|--------------------------------------------------------------------------
|
| Run in the default harness on purpose. The meter suite switches the endpoint on, so it
| is the wrong place to assert that it starts off — `createApplication()` there still
| applies that harness's own environment, and the assertion inverts.
|
*/

it('leaves the strength-meter endpoint off', function (): void {
    // An unauthenticated endpoint that receives passwords is opt-in. A package that
    // registers one by default adds an attack surface to every application that installs
    // it for the validation rules alone.
    expect(config('laranail.password.meter.enabled'))->toBeFalse()
        ->and(Route::has('laranail-password.meter'))->toBeFalse();
});

it('keeps no password archive unless a policy asks for one', function (): void {
    // keep = 0 means the reuse rule still refuses the password currently in force — see
    // the reuse tests — but nothing is written to the archive table. Storing old hashes
    // for an application that never checks them is data held for no reason.
    expect(config('laranail.password.policy.keep'))->toBe(0);
});

it('does not expire passwords by default', function (): void {
    // Forced rotation on a schedule is not current guidance (NIST SP 800-63B), so the
    // package ships it available and unused rather than on.
    expect(config('laranail.password.policy.maximum_age_days'))->toBeNull();
});

it('guards a rollback and leaves a forward migration alone', function (): void {
    // Rolling back drops the archive, which no later migration can restore. Migrating
    // forward is the ordinary install step and prompting for it would train the prompt away.
    expect(config('laranail.password.guard.rollback.guarded'))->toBeTrue()
        ->and(config('laranail.password.guard.migrate.guarded'))->toBeFalse();
});

it('asks for score 3 at 12 characters', function (): void {
    // 12 is the first length a random password reaches score 4 at under this engine, so a
    // floor of 3 at 12 accepts a strong chosen passphrase while refusing the shapes the
    // engine recognises — see the pinned length-to-score test.
    expect(config('laranail.password.policy.minimum_score'))->toBe(3)
        ->and(config('laranail.password.policy.minimum_length'))->toBe(12);
});
