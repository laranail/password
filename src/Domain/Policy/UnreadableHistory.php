<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Policy;

/**
 * What the reuse rule does when the archive cannot be read at all.
 *
 * An enum rather than the string the retired package read from config, so a typo is a
 * build-time error instead of a silent fall-through to the stricter branch. `'Degrade'`
 * misspelled resolved to "not degrade", which is the safe direction but still means the
 * configured behaviour was never applied and nothing said so.
 */
enum UnreadableHistory: string
{
    /**
     * Refuse the change with a validation message.
     *
     * The default, and it is a security decision rather than a preference: a password
     * change is a security operation, and letting a possibly reused password through
     * because a table was unreachable is the worse error.
     */
    case Refuse = 'fail';

    /** Report the exception and let the change through. Availability over the check. */
    case Allow = 'degrade';

    /** Read a configured value, falling back to the safe branch rather than throwing. */
    public static function fromConfig(mixed $value): self
    {
        return self::tryFrom(is_string($value) ? $value : '') ?? self::Refuse;
    }
}
