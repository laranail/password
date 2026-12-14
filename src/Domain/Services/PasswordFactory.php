<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Services;

use Simtabi\Laranail\Password\Domain\Contracts\PasswordScorer;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordRecipe;
use Simtabi\Laranail\Password\Domain\Exceptions\CouldNotGeneratePassword;

/**
 * Draws one random password from a validated recipe.
 *
 * Every draw comes from `random_int()`, PHP's CSPRNG, including the shuffle — a
 * `str_shuffle()` or `shuffle()` at the end would undo the whole thing, because both use
 * the non-cryptographic Mt19937 generator whose state is recoverable from its output.
 *
 * It holds no validation. The recipe already refused anything unsatisfiable, so there is
 * no branch here for a length below the class count or an empty alphabet, and no way to
 * reach this with one.
 */
final readonly class PasswordFactory
{
    public function __construct(private PasswordScorer $scorer) {}

    public function generate(PasswordRecipe $recipe): string
    {
        if (! $recipe->wantsScoring()) {
            return $this->draw($recipe);
        }

        // Draw and re-score rather than nudging a weak candidate into compliance: any
        // deterministic repair ("append a digit") is a transformation an attacker applies
        // for free, and it concentrates the output on exactly the shapes they try first.
        for ($attempt = 0; $attempt < PasswordRecipe::MAX_ATTEMPTS; $attempt++) {
            $candidate = $this->draw($recipe);

            if ($this->scorer->score($candidate)->isAtLeast($recipe->minimumScore)) {
                return $candidate;
            }
        }

        throw CouldNotGeneratePassword::afterAttempts(
            PasswordRecipe::MAX_ATTEMPTS,
            $recipe->length,
            $recipe->minimumScore,
        );
    }

    /** @return list<string> */
    public function generateMany(PasswordRecipe $recipe, int $count): array
    {
        $passwords = [];

        for ($i = 0; $i < $count; $i++) {
            $passwords[] = $this->generate($recipe);
        }

        return $passwords;
    }

    private function draw(PasswordRecipe $recipe): string
    {
        $characters = [];

        // One character per enabled class first, so "include symbols" is a guarantee
        // rather than a probability. At length 16 over 4 classes a uniform draw omits
        // symbols about 1 run in 100; a caller who asked for them would not know which.
        foreach ($recipe->classAlphabets() as $pool) {
            $characters[] = $this->pick($pool);
        }

        $alphabet = $recipe->alphabet();

        for ($i = count($characters); $i < $recipe->length; $i++) {
            $characters[] = $this->pick($alphabet);
        }

        return $this->shuffled($characters);
    }

    /** @param non-empty-string $pool */
    private function pick(string $pool): string
    {
        return $pool[random_int(0, strlen($pool) - 1)];
    }

    /**
     * Fisher–Yates, drawing each swap index from the CSPRNG.
     *
     * The seeded characters are at the front of the array before this runs, so without a
     * shuffle every generated password would begin with one lowercase, one uppercase, one
     * digit and one symbol in recipe order — a four-character crib on every password the
     * package ever issued.
     *
     * @param list<string> $characters
     */
    private function shuffled(array $characters): string
    {
        for ($i = count($characters) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$characters[$i], $characters[$j]] = [$characters[$j], $characters[$i]];
        }

        return implode('', $characters);
    }
}
