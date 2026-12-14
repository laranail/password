<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Services;

use Simtabi\Laranail\Password\Domain\ValueObjects\WordList;
use Simtabi\Laranail\Password\Domain\ValueObjects\PassphraseRecipe;

/**
 * Draws one random passphrase from a validated recipe and a word list.
 *
 * Words are drawn **with** replacement, deliberately. Drawing without it would leak a
 * fact about every phrase — that no word repeats — and shrink the keyspace with each
 * draw; the entropy figure the recipe reports assumes independent draws, and this is
 * what makes that figure true.
 */
final readonly class PassphraseFactory
{
    public function __construct(private WordList $words) {}

    public function generate(PassphraseRecipe $recipe): string
    {
        $drawn = [];
        $pool = $this->words->words;
        $last = count($pool) - 1;

        for ($i = 0; $i < $recipe->words; $i++) {
            $word = $pool[random_int(0, $last)];

            $drawn[] = $recipe->capitalize ? ucfirst($word) : $word;
        }

        $phrase = implode($recipe->separator, $drawn);

        // Appended for the composition rules a policy elsewhere may demand ("must contain
        // a digit"), not for strength — the recipe's entropy figure excludes it, because a
        // single trailing digit is one of ten guesses an attacker makes for free.
        return $recipe->appendNumber ? $phrase . random_int(0, 9) : $phrase;
    }

    /** @return list<string> */
    public function generateMany(PassphraseRecipe $recipe, int $count): array
    {
        $phrases = [];

        for ($i = 0; $i < $count; $i++) {
            $phrases[] = $this->generate($recipe);
        }

        return $phrases;
    }

    public function wordList(): WordList
    {
        return $this->words;
    }
}
