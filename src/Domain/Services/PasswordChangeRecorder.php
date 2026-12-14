<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\Contracts\StateRepository;
use Simtabi\Laranail\Password\Domain\Contracts\HistoryRepository;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;

/**
 * Records one password change: archive the outgoing hash, prune, and update the
 * account's state — as **one** transaction.
 *
 * The transaction is the whole reason this class exists rather than two calls at the
 * call site. Those two writes used to run as separate transactions, and the window
 * between them has two bad outcomes that no test of either half can see: a failure after
 * the archive leaves `change_required_at` still set, so the account holder is told to
 * change a password they just changed; a failure after the state write leaves the
 * outgoing password unarchived, so the reuse check silently stops covering it and the
 * account can move straight back to it.
 *
 * Neither is a crash — both leave the application running and answering, with its own
 * record of what happened now wrong.
 */
final readonly class PasswordChangeRecorder
{
    public function __construct(
        private ConnectionInterface $connection,
        private HistoryRepository $history,
        private StateRepository $state,
    ) {}

    /**
     * @param HashedPassword|null $outgoing The hash being replaced, or null for an
     *                                      account's first password — there is nothing to
     *                                      archive, and an account that has never had one
     *                                      cannot have reused it.
     */
    public function record(
        Authenticatable $user,
        ?HashedPassword $outgoing,
        PasswordOrigin $origin,
        Keep $keep,
        ?CarbonImmutable $at = null,
    ): void {
        $at ??= CarbonImmutable::now();

        $this->connection->transaction(function () use ($user, $outgoing, $origin, $keep, $at): void {
            if ($outgoing instanceof HashedPassword && ! $keep->isNone()) {
                $this->history->record($user, $outgoing, $keep, $origin);
            }

            $this->state->passwordChanged($user, $origin, $at);
        });
    }

    /** Forget everything this package holds about an account — deletion, or an erasure request. */
    public function forget(Authenticatable $user): void
    {
        $this->connection->transaction(function () use ($user): void {
            $this->history->forget($user);
            $this->state->forget($user);
        });
    }
}
