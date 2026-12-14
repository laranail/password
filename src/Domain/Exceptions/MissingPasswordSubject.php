<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Exceptions;

use LogicException;

/**
 * A reuse check that does not know whose history to check.
 *
 * Thrown rather than passed, and the choice is deliberate. The two quiet alternatives are
 * both worse than an exception:
 *
 * - **Passing** makes the rule a silent no-op on exactly the form where reuse matters
 *   most — a password reset, where nobody is signed in — while still appearing in the
 *   rule list, which is what stops anyone looking.
 * - **Failing** rejects a legitimate reset for a wiring mistake, and tells the account
 *   holder their new password was used before when nothing was checked at all.
 *
 * Every reset flow already knows which account it is resetting; that is what the token
 * identifies. So the subject is always available, and its absence is a bug in the
 * validation setup rather than a state a request can be in.
 */
final class MissingPasswordSubject extends LogicException implements PasswordException
{
    public static function forReuseCheck(): self
    {
        return new self(
            'The reuse check does not know which account to check. Nobody is authenticated, so '
            . 'pass the account explicitly with ->for($user) — a password-reset flow has it from '
            . 'the token. For a registration form, where there is genuinely no account yet, say so '
            . 'with ->forNewAccount().',
        );
    }
}
