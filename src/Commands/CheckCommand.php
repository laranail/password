<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Commands;

use Simtabi\Laranail\Password\PasswordManager;
use Illuminate\Contracts\Translation\Translator;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/**
 * Score a password, with translated feedback.
 *
 * Deliberately takes **no** password argument. The value is always read through a hidden
 * prompt, so it never lands in shell history, in the process list where any other user on
 * the machine can read it with `ps`, or in a CI log. It is never echoed back either — the
 * output is the score and the feedback, nothing else.
 */
final class CheckCommand extends Command
{
    use SupportsNamespacedNames;

    protected $signature = 'laranail::password.check';

    protected $description = 'Score a password (0-4) with translated feedback. Prompts; never echoes.';

    public function handle(PasswordManager $password, Translator $translator): int
    {
        $candidate = $this->secret('Password to score');

        if (! is_string($candidate) || $candidate === '') {
            $this->error('Nothing to score.');

            return self::FAILURE;
        }

        $score = $password->score($candidate);
        $floor = $password->policy()->minimumScore;
        $passes = $score->isAtLeast($floor);

        $this->line("Score: {$score->score}/4" . ($passes ? '' : " — below this application's floor of {$floor}"));

        if ($score->guessesLog10 !== null) {
            $this->line(sprintf('Guesses: 10^%.1f', $score->guessesLog10));
        }

        foreach ($score->messages($translator) as $message) {
            $this->line("  - {$message}");
        }

        return $passes ? self::SUCCESS : self::FAILURE;
    }
}
