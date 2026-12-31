<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Commands;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\PasswordManager;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\Exceptions\InvalidKeep;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/**
 * Trim each account's archive to the newest keep-N.
 *
 * The repository already prunes inline on every record, so this is the sweep for history
 * written before the package, for imported data, and for a keep-N that was lowered. It is
 * a privacy control as much as a housekeeping one: keep-N is what bounds how long old
 * credential hashes linger.
 *
 * **Two defects in the version this replaces made it dangerous, and both are fixed here.**
 * `--user=<uuid>` was gated on `is_numeric()`, so a UUID failed the test, the filter was
 * never applied, and the command pruned **every account** while reporting the one the
 * operator asked for. And `--keep=-1` reached the pruner, which asked for the newest −1
 * rows, got nothing, and deleted every archived hash for every account.
 */
final class PruneCommand extends Command
{
    use ConfirmableTrait;
    use SupportsNamespacedNames;

    protected $signature = 'laranail::password.prune
        {--user= : Prune one account by key; omit for all}
        {--keep= : Override the configured keep-N}
        {--model= : The user model; defaults to the application\'s own auth provider}
        {--force : Skip the confirmation}';

    protected $description = 'Trim stored password history to the newest keep-N entries per account.';

    public function handle(PasswordManager $password, Config $config): int
    {
        // The application already records its user model, in the framework's own auth
        // config. A second key of ours restating it would be a hidden input with no single
        // owner, which is how the rule in the package this replaces came to pass silently
        // whenever the two disagreed.
        $model = $this->option('model') ?? $config->get('auth.providers.users.model');

        if (! is_string($model) || ! is_subclass_of($model, Model::class)) {
            $this->error('No Eloquent user model: pass --model, or set auth.providers.users.model.');

            return self::FAILURE;
        }

        try {
            $keep = Keep::fromMixed($this->option('keep'), $password->policy()->keep);
        } catch (InvalidKeep $exception) {
            // Reported rather than coerced. `--keep=five` and `--keep=-1` both meant
            // something, and silently substituting a default for either is how an operator
            // ends up believing a sweep did what they asked.
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $query = $model::query();
        $one = $this->option('user');
        $single = is_scalar($one) && (string) $one !== '';

        // `--user="$ID"` with an unset variable asked for one account, not all of them.
        if ($one === '') {
            $this->error('--user was given no key. Omit it to act on every account.');

            return self::FAILURE;
        }

        // No is_numeric() gate. The key is passed through as given, so a UUID, a ULID and
        // an integer all filter correctly — and a key that matches nothing prunes nothing,
        // rather than falling through to the whole table.
        if ($single) {
            $query->whereKey((string) $one);
        }

        if ($keep->isNone() && ! $this->confirmToProceed(
            'Keep-N is 0, so this deletes EVERY archived hash for ' . ($single ? 'that account' : 'every account') . '.',
            // Always, not only in production: ConfirmableTrait's default callback asks
            // the environment, and an irreversible delete is irreversible on staging too.
            static fn (): bool => true,
        )) {
            return self::FAILURE;
        }

        $accounts = 0;
        $removed = 0;

        foreach ($query->lazyById() as $user) {
            if (! $user instanceof Authenticatable) {
                continue;
            }

            $accounts++;
            $removed += $password->prune($user, $keep);
        }

        // The count of accounts INSPECTED, not just those that lost rows: a sweep that
        // examined nothing and a sweep that found nothing to do read identically otherwise,
        // and only one of them is working.
        $this->line("Pruned {$removed} archived hash(es) across {$accounts} account(s), keeping {$keep->value} each.");

        return self::SUCCESS;
    }
}
