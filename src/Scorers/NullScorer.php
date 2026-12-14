<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Scorers;

use SensitiveParameter;
use Simtabi\Laranail\Password\Domain\ValueObjects\Score;
use Simtabi\Laranail\Password\Domain\Contracts\PasswordScorer;

/**
 * A scorer that rates everything at the top and suggests nothing.
 *
 * For a test suite whose subject is not strength — a reuse-history test should not pay
 * zxcvbn's dictionary build, nor fail because a generated fixture scored 2. It is **not**
 * a fallback: binding this in production would make `->atLeast(4)` and the strength rule
 * pass everything while reporting success, which is the exact shape of bypassable
 * validation the rules exist to prevent. Nothing in the package binds it, and the
 * provider never falls back to it.
 */
final readonly class NullScorer implements PasswordScorer
{
    public function __construct(private int $score = Score::MAXIMUM) {}

    public function score(#[SensitiveParameter] string $password, array $userInputs = []): Score
    {
        return new Score($this->score);
    }
}
