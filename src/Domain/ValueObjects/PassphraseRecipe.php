<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\ValueObjects;

use Simtabi\Laranail\Password\Domain\Exceptions\InvalidPasswordRecipe;

/**
 * A validated instruction for generating one random passphrase.
 *
 * The floor is four words, not one. A three-word phrase from a 7,776-word list carries
 * about 38.8 bits, which is inside the reach of an offline attack against a fast hash;
 * four carries about 51.7. A builder that will accept `->words(1)` is a builder that
 * hands out a single dictionary word and calls it a passphrase.
 */
final readonly class PassphraseRecipe
{
    public const int MIN_WORDS = 4;

    public const int MAX_WORDS = 64;

    public const int MAX_SEPARATOR_LENGTH = 8;

    public function __construct(
        public int $words,
        public string $separator = '-',
        public bool $capitalize = false,
        public bool $appendNumber = false,
    ) {
        if ($words < self::MIN_WORDS || $words > self::MAX_WORDS) {
            throw InvalidPasswordRecipe::wordCountOutOfRange($words, self::MIN_WORDS, self::MAX_WORDS);
        }

        if (mb_strlen($separator) > self::MAX_SEPARATOR_LENGTH) {
            throw InvalidPasswordRecipe::separatorTooLong(self::MAX_SEPARATOR_LENGTH);
        }
    }

    public static function default(int $words = 6): self
    {
        return new self($words);
    }

    /**
     * Shannon entropy of the word draws alone, in bits, for a list of $listSize words.
     *
     * Deliberately ignores capitalisation and the appended digit: both are predictable
     * transformations an attacker applies for free once the shape is known, and counting
     * them would overstate the strength of exactly the options people reach for to feel
     * safer.
     */
    public function entropyBits(int $listSize): float
    {
        return $this->words * log($listSize, 2);
    }
}
