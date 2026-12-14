<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\ValueObjects;

use SensitiveParameter;
use Simtabi\Laranail\Password\Domain\Exceptions\InvalidHashedPassword;

/**
 * An already-hashed password, and the only type the repositories accept.
 *
 * The name is the contract: nothing plaintext may be wrapped in this, and the type is
 * what lets the repository signatures say so instead of a docblock asking nicely. It
 * also retires the `is_string($hash) && $hash !== ''` guard that the packages this one
 * replaces repeated at four call sites — an empty hash is now unrepresentable rather
 * than defended against over and over.
 *
 * It deliberately has **no** `__toString()`. A value that stringifies lands in log
 * lines, exception messages and `dd()` output by accident; reading the hash is an
 * explicit `->value`.
 */
final readonly class HashedPassword
{
    private function __construct(public string $value) {}

    public static function of(#[SensitiveParameter] string $hash): self
    {
        if (trim($hash) === '') {
            throw InvalidHashedPassword::empty();
        }

        return new self($hash);
    }

    /** For the many places a hash is optional: a first password has no outgoing one. */
    public static function ofNullable(#[SensitiveParameter] mixed $hash): ?self
    {
        return is_string($hash) && trim($hash) !== '' ? new self($hash) : null;
    }

    /**
     * Constant-time comparison against another hash.
     *
     * Only ever hash-to-hash — this is the double-submit guard, not password
     * verification. Verifying a candidate is the hasher's job, because the salt differs
     * per entry and no equality check can stand in for it.
     */
    public function equals(self $other): bool
    {
        return hash_equals($this->value, $other->value);
    }
}
