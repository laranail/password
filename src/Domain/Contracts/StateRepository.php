<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordSnapshot;

/**
 * The per-account facts about the password that is current: when it was set, how it came
 * to be, and whether a change has been forced.
 *
 * Exactly one row per account, so every write is an upsert against a unique key rather
 * than a read-then-write. Two concurrent password changes in the same second must not be
 * able to produce two rows, and a check-then-insert cannot promise that.
 */
interface StateRepository
{
    /** Never null: an account with no row reads as {@see PasswordSnapshot::empty()}. */
    public function snapshot(Authenticatable $user): PasswordSnapshot;

    /**
     * Record that the password changed, clearing any outstanding change requirement.
     *
     * Satisfying the requirement is part of this operation, not a second call: a change
     * that recorded the new password and left `change_required_at` set would lock the
     * account holder into a loop they have already escaped.
     */
    public function passwordChanged(
        Authenticatable $user,
        PasswordOrigin $origin,
        ?CarbonImmutable $at = null,
    ): void;

    /** Force a change at next sign-in. Re-requiring an already-required change is a no-op. */
    public function requireChange(Authenticatable $user, ?string $reason = null): void;

    /** Lift a forced change without the password having been changed — an administrator's reversal. */
    public function clearChangeRequirement(Authenticatable $user): void;

    /** Forget this account's state row. */
    public function forget(Authenticatable $user): void;
}
