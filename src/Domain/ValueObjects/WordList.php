<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\ValueObjects;

use Simtabi\Laranail\Password\Domain\Exceptions\InvalidPasswordRecipe;

/**
 * The words a passphrase is drawn from.
 *
 * The bundled default is the EFF large wordlist, CC-BY 3.0 US and (c) Electronic Frontier
 * Foundation; the notice ships beside it as
 * resources/data/eff-large-wordlist.LICENSE, and docs/credits.md carries the full credits.
 *
 * A value object rather than a bare array because the two facts that make a draw secure
 * — how many words there are, and that they are distinct — are properties of the list,
 * and a caller handed `array $words` has to re-establish both. `size()` is what the
 * entropy figure is computed from, so a list that silently shrank would overstate every
 * passphrase it produced.
 */
final readonly class WordList
{
    /**
     * Below this, a passphrase is not one.
     *
     * The bundled EFF large list is 7,776 words (6^5, one per five dice rolls) at about 12.9
     * bits per word. A 1,000-word list gives 9.97, so four words fall from 51.7 bits to
     * 39.9 — the floor exists so a truncated or mis-parsed file fails loudly instead of
     * quietly producing weaker phrases that still look like passphrases.
     */
    public const int MINIMUM_SIZE = 1024;

    /** @param non-empty-list<non-empty-string> $words */
    private function __construct(public array $words) {}

    /** @param list<string> $words */
    public static function of(array $words): self
    {
        $clean = [];

        foreach ($words as $word) {
            $trimmed = trim($word);

            if ($trimmed !== '') {
                $clean[$trimmed] = true;
            }
        }

        $distinct = array_keys($clean);

        if (count($distinct) < self::MINIMUM_SIZE) {
            throw InvalidPasswordRecipe::wordListTooSmall(count($distinct), self::MINIMUM_SIZE);
        }

        /** @var non-empty-list<non-empty-string> $distinct */
        return new self($distinct);
    }

    /**
     * Read a newline-delimited list from disk.
     *
     * Tolerates the diceware TSV shape — `11111\tabacus` — by taking the last tab-separated
     * field, so the canonical EFF file works whether or not the roll column was stripped.
     * Line endings are normalised, because a file committed on Windows otherwise yields
     * words ending in a carriage return that no `str_contains` ever matches.
     */
    public static function fromFile(string $path): self
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw InvalidPasswordRecipe::wordListUnreadable($path);
        }

        $words = [];

        foreach (preg_split('/\R/', $contents) ?: [] as $line) {
            $fields = explode("\t", $line);
            $words[] = end($fields);
        }

        return self::of($words);
    }

    public function size(): int
    {
        return count($this->words);
    }

    /** Bits of entropy one draw from this list contributes. */
    public function bitsPerWord(): float
    {
        return log($this->size(), 2);
    }
}
