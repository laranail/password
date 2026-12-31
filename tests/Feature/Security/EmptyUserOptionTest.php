<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

/**
 * `--user="$ID"` with an empty variable must not mean every account.
 */
it('refuses an empty --user rather than acting on every account', function (string $command): void {
    $user = User::query()->create([
        'name'     => 'Only',
        'email'    => 'only@example.test',
        'password' => bcrypt(TestCredentials::password()),
    ]);
    $user->requirePasswordChange('incident');

    $this->artisan($command, ['--user' => '', '--force' => true])->assertFailed();

    expect(DB::table('laranail_password_states')->whereNotNull('change_required_at')->count())->toBe(1);
})->with(['require-change' => ['laranail::password.require-change'], 'prune' => ['laranail::password.prune']]);

it('refuses an empty --user when lifting the requirement', function (): void {
    $user = User::query()->create([
        'name'     => 'Only',
        'email'    => 'only@example.test',
        'password' => bcrypt(TestCredentials::password()),
    ]);
    $user->requirePasswordChange('incident');

    $this->artisan('laranail::password.require-change', ['--user' => '', '--clear' => true, '--force' => true])->assertFailed();

    expect(DB::table('laranail_password_states')->whereNotNull('change_required_at')->count())->toBe(1);
});
