<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\ValueObjects;

use Simtabi\Laranail\Password\Domain\Exceptions\InvalidKeep;

/**
 * How many previous passwords are remembered and refused — validated once, here, so no
 * caller downstream has to.
 *
 * It exists because an `int` could not carry the two facts that matter about this
 * number, and both cost real defects in the packages this one replaces:
 *
 * - **A negative keep is not "keep nothing", it is a bug.** `prune --keep=-1` used to
 *   reach the pruner, which asked the database for the newest −1 rows, got an empty
 *   keep-set, and deleted every archived hash for every user. No confirmation, and
 *   nothing a rollback restores (audit PH-3).
 * - **A keep has a ceiling, because each remembered hash costs a verification.** The
 *   reuse check runs `keep + 1` hash verifications at the application's own cost factor
 *   — roughly 250 ms each at bcrypt cost 12 — on a password-reset form that need not be
 *   authenticated. There was no cap at all (audit PH-7).
 *
 * Zero is representable and is spelled {@see self::none()}, so "remember nothing" reads
 * as a decision at the call site rather than as a number that happened to be zero.
 */
final readonly class Keep
{
    /**
     * Above this a reuse check costs more than the request it is in.
     *
     * Not a performance tuning knob: it is the point past which the feature becomes a
     * denial-of-service primitive against the application that enabled it. An estate
     * needing more should prune on a schedule rather than compare on every submission.
     */
    public const int MAX = 100;

    private function __construct(public int $value) {}

    public static function of(int $value): self
    {
        if ($value < 0 || $value > self::MAX) {
            throw InvalidKeep::outOfRange($value, self::MAX);
        }

        return new self($value);
    }

    /** Remember nothing: the reuse check passes everything and a prune empties the archive. */
    public static function none(): self
    {
        return new self(0);
    }

    /**
     * From a config value or a command option, which may be anything.
     *
     * A value that is not a whole number is a mistake worth reporting rather than
     * silently replacing with a default — `--keep=five` meant something.
     */
    public static function fromMixed(mixed $value, self $fallback): self
    {
        if ($value === null) {
            return $fallback;
        }

        if (is_int($value)) {
            return self::of($value);
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return self::of((int) $value);
        }

        throw InvalidKeep::notNumeric(is_scalar($value) ? (string) $value : get_debug_type($value));
    }

    public function isNone(): bool
    {
        return $this->value === 0;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
