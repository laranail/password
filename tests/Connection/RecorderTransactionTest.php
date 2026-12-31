<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Facades\Password;
use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Password\Domain\Contracts\StateRepository;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordSnapshot;

/**
 * The transaction has to be opened on the connection the rows are written to, or it protects nothing.
 */
it('rolls the archived hash back on the configured connection when the state write fails', function (): void {
    app()->instance(StateRepository::class, new class implements StateRepository
    {
        public function snapshot(Authenticatable $user): PasswordSnapshot
        {
            return PasswordSnapshot::empty();
        }

        public function passwordChanged(Authenticatable $user, PasswordOrigin $origin, ?CarbonImmutable $at = null): void
        {
            throw new RuntimeException('the state write failed');
        }

        public function requireChange(Authenticatable $user, ?string $reason = null): void {}

        public function clearChangeRequirement(Authenticatable $user): void {}

        public function forget(Authenticatable $user): void {}
    });

    $user = User::query()->create([
        'name'     => 'Rollback',
        'email'    => 'rollback@example.test',
        'password' => bcrypt(TestCredentials::password('current')),
    ]);
    $outgoing = HashedPassword::of(bcrypt(TestCredentials::password('previous')));

    expect(fn () => Password::recordChange($user, $outgoing, PasswordOrigin::Chosen, Keep::of(5)))
        ->toThrow(RuntimeException::class, 'the state write failed')
        ->and(DB::connection('password_store')->table('laranail_password_history')->count())->toBe(0);
});
