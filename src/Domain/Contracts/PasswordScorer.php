<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Contracts;

use SensitiveParameter;
use Simtabi\Laranail\Password\Domain\ValueObjects\Score;

/**
 * Scores a candidate password.
 *
 * The seam that keeps zxcvbn replaceable: nothing outside the implementation sees the
 * engine's own result shape, and nothing inside it decides policy. An implementation
 * returns a verdict; whether that verdict is good enough is the policy's call.
 */
interface PasswordScorer
{
    /**
     * @param list<string> $userInputs Values an attacker would guess first for this
     *                                 person — their email, name, the site's own name.
     *                                 Never secrets, and never logged by an implementation.
     */
    public function score(#[SensitiveParameter] string $password, array $userInputs = []): Score;
}
