<?php

declare(strict_types=1);

use ZxcvbnPhp\Zxcvbn;
use Simtabi\Laranail\Password\Scorers\ZxcvbnScorer;

/**
 * The engine's work grows with the square of the length and with every way of reading the
 * substitution characters (`@` for a, `|` for i or l). Unbounded, one short request is seconds to
 * minutes of CPU on a form nobody has signed in to. The bound is asserted on what the engine is
 * handed, not on a stopwatch.
 */
function recordingEngine(): Zxcvbn
{
    return new class extends Zxcvbn
    {
        public string $scored = '';

        /**
         * @param array<array-key, mixed> $userInputs
         *
         * @return array<string, mixed>
         */
        public function passwordStrength(string $password, array $userInputs = []): array
        {
            $this->scored = $password;

            return ['score' => 0];
        }
    };
}

/** How many ways the engine can read the substitution characters in a string. */
function substitutionReadings(string $password): int
{
    $table = [
        'a' => '4@', 'b' => '8', 'c' => '({[<', 'e' => '3', 'g' => '69', 'i' => '1!|',
        'l' => '1|7', 'o' => '0', 's' => '$5', 't' => '+7', 'x' => '%', 'z' => '2',
    ];
    $readings = 1;

    foreach ($table as $substitutes) {
        $readings *= max(1, count(array_intersect(str_split($substitutes), str_split($password))));
    }

    return $readings;
}

it('hands the engine no more than a bounded amount of work', function (string $password): void {
    $engine = recordingEngine();

    (new ZxcvbnScorer($engine))->score($password);

    expect(mb_strlen($engine->scored))->toBeLessThanOrEqual(100)
        ->and(substitutionReadings($engine->scored))->toBeLessThanOrEqual(16)
        ->and(str_starts_with($password, $engine->scored))->toBeTrue();
})->with([
    'very long'                => [str_repeat('abcdefgh', 512)],
    'dense with substitutions' => [str_repeat('4@8({[<369!1|7$50+%2', 10)],
]);

it('scores an ordinary password whole', function (): void {
    $engine = recordingEngine();
    $password = bin2hex(random_bytes(12)) . '-Zq!';

    (new ZxcvbnScorer($engine))->score($password);

    expect(mb_strlen($engine->scored))->toBeGreaterThanOrEqual(16);
});
