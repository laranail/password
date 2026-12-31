<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Schema;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Password\Eloquent\Concerns\HasPassword;

/**
 * A soft-deleted account can be restored, so an incident reset has to reach it.
 */
if (! class_exists(TrashableAccount::class)) {
    class TrashableAccount extends Authenticatable
    {
        use HasPassword;
        use SoftDeletes;

        protected $table = 'users';

        protected $guarded = [];
    }
}

it('requires and lifts a change on soft-deleted accounts too', function (array $only): void {
    Schema::table('users', fn (Blueprint $table) => $table->softDeletes());
    $account = TrashableAccount::query()->create([
        'name'     => 'Gone',
        'email'    => 'gone@example.test',
        'password' => bcrypt(TestCredentials::password()),
    ]);
    $account->delete();
    $options = ['--model' => TrashableAccount::class, '--force' => true] + ($only === [] ? [] : ['--user' => (string) $account->getKey()]);

    $this->artisan('laranail::password.require-change', $options)->assertSuccessful();
    expect($account->refreshPasswordSnapshot()->passwordChangeRequired())->toBeTrue();

    $this->artisan('laranail::password.require-change', $options + ['--clear' => true])->assertSuccessful();
    expect($account->refreshPasswordSnapshot()->passwordChangeRequired())->toBeFalse();
})->with(['every account' => [[]], 'one account' => [['one']]]);
