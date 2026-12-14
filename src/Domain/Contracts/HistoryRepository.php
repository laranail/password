<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;

/**
 * The archive of previous password hashes, newest first.
 *
 * It stores hashes and nothing else. No plaintext is accepted at this boundary, which is
 * why {@see HashedPassword} is the parameter type: a repository that took `string` could
 * be handed either, and nothing in the signature would say which was meant.
 */
interface HistoryRepository
{
    /**
     * Archive the hash the account is moving away from, then prune to $keep.
     *
     * Idempotent for a repeated hash: archiving the same hash twice for the same account
     * records one entry. A save that fires the underlying event twice must not consume
     * two of the remembered slots, which is what would silently shorten the window the
     * reuse check actually covers.
     */
    public function record(
        Authenticatable $user,
        HashedPassword $hash,
        Keep $keep,
        ?PasswordOrigin $origin = null,
    ): void;

    /**
     * The newest $keep hashes for this account, newest first.
     *
     * @return list<HashedPassword>
     */
    public function recent(Authenticatable $user, Keep $keep): array;

    /** Drop everything past the newest $keep entries. Returns how many rows went. */
    public function prune(Authenticatable $user, Keep $keep): int;

    /**
     * When each remembered password stopped being current, newest first, at most $keep.
     *
     * For an account page or an audit — "you last changed your password on …", or the dates
     * a reviewer needs — without handing out a hash. A row is written at the moment its
     * password is replaced, so each time is a password change.
     *
     * Part of this contract rather than a separate optional interface. The package this
     * replaces kept its timeline apart so a third-party store written against its first
     * release kept compiling; that reason does not transfer to a package at version 0 with
     * one shipped implementation, and an `instanceof` check against an interface with a
     * single implementor is an extension point nothing reads.
     *
     * @return list<CarbonImmutable>
     */
    public function changedAt(Authenticatable $user, Keep $keep): array;

    /** Forget this account's archive entirely — account deletion, or an erasure request. */
    public function forget(Authenticatable $user): void;
}
