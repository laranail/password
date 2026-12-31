<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Commands;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\PasswordManager;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/**
 * Force a password change at next sign-in, for one account or for all of them.
 *
 * The all-accounts form is what an incident response needs and is also the most
 * disruptive thing this package can do, so it is confirmed before it runs and the reason
 * is stored rather than announced and discarded — the sign-in screen can then say what it
 * is asking for, which is the difference between a forced change people comply with and
 * one they report as a breach.
 */
final class RequireChangeCommand extends Command
{
    use ConfirmableTrait;
    use SupportsNamespacedNames;

    protected $signature = 'laranail::password.require-change
        {--user= : One account by key; omit for all}
        {--reason= : Why, shown to the account holder}
        {--clear : Lift the requirement instead of setting it}
        {--model= : The user model; defaults to the application\'s own auth provider}
        {--force : Skip the confirmation}';

    protected $description = 'Require (or lift) a password change at next sign-in.';

    public function handle(PasswordManager $password, Config $config): int
    {
        $model = $this->option('model') ?? $config->get('auth.providers.users.model');

        if (! is_string($model) || ! is_subclass_of($model, Model::class)) {
            $this->error('No Eloquent user model: pass --model, or set auth.providers.users.model.');

            return self::FAILURE;
        }

        $one = $this->option('user');
        $single = is_scalar($one) && (string) $one !== '';

        // `--user="$ID"` with an unset variable asked for one account, not all of them.
        if ($one === '') {
            $this->error('--user was given no key. Omit it to act on every account.');

            return self::FAILURE;
        }
        $clearing = $this->option('clear') === true;

        // Soft-deleted accounts too: one that is restored must not come back without the reset.
        $query = $model::query()->withoutGlobalScope(SoftDeletingScope::class);

        if ($single) {
            $query->whereKey((string) $one);
        }

        if (! $single && ! $this->confirmToProceed(
            $clearing
                ? 'This lifts the password-change requirement for EVERY account.'
                : 'This requires a password change for EVERY account at next sign-in.',
            static fn (): bool => true,
        )) {
            return self::FAILURE;
        }

        $reason = $this->option('reason');
        $touched = 0;

        foreach ($query->lazyById() as $user) {
            if (! $user instanceof Authenticatable) {
                continue;
            }

            $touched++;

            if ($clearing) {
                $password->clearChangeRequirement($user);
            } else {
                $password->requireChange($user, is_string($reason) ? $reason : null);
            }
        }

        $this->line(($clearing ? 'Lifted' : 'Required') . " a password change for {$touched} account(s).");

        return self::SUCCESS;
    }
}
