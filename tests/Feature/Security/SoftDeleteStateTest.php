<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Eloquent\Concerns\HasPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;

/**
 * Deactivating and restoring an account must not lift a forced password change.
 */
if (! class_exists(SoftAccount::class)) {
    class SoftAccount extends Authenticatable
    {
        use HasPassword;
        use SoftDeletes;

        protected $table = 'users';

        protected $guarded = [];
    }
}

function softAccount(): SoftAccount
{
    Schema::table('users', fn (Blueprint $table) => $table->softDeletes());

    $account = SoftAccount::query()->create([
        'name'     => 'Soft',
        'email'    => 'soft@example.test',
        'password' => bcrypt(TestCredentials::password()),
    ]);
    $account->recordPasswordChange(HashedPassword::of(bcrypt(TestCredentials::password('previous'))), keep: Keep::of(5));
    $account->requirePasswordChange('exposed');

    return $account;
}

it('keeps a forced change through a soft delete and restore, without the history', function (): void {
    $account = softAccount();
    $account->delete();
    $account->restore();

    expect($account->refreshPasswordSnapshot()->passwordChangeRequired())->toBeTrue()
        ->and($account->passwordSetAt())->not->toBeNull()
        ->and(DB::table('laranail_password_history')->count())->toBe(0);
});

it('removes everything on a force delete', function (): void {
    $account = softAccount();
    $account->delete();
    $account->forceDelete();

    expect(DB::table('laranail_password_states')->count())->toBe(0)
        ->and(DB::table('laranail_password_history')->count())->toBe(0);
});
