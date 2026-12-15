<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Builders;

use Simtabi\Laranail\Password\Domain\ValueObjects\WordList;
use Simtabi\Laranail\Password\Domain\Services\PassphraseFactory;
use Simtabi\Laranail\Password\Domain\ValueObjects\PassphraseRecipe;

/**
 * Fluent, **immutable** builder for a diceware-style passphrase.
 *
 * ```php
 * $phrase = Password::passphrase()->words(6)->separator('.')->capitalize()->generate();
 * ```
 *
 * Immutability matters here for the same reason it does in {@see PasswordBuilder}: a
 * shared base whose word count a later caller lowered would weaken every phrase drawn
 * from it afterwards, silently.
 */
final readonly class PassphraseBuilder
{
    private function __construct(
        private PassphraseFactory $factory,
        private int $words = 6,
        private string $separator = '-',
        private bool $capitalize = false,
        private bool $appendNumber = false,
    ) {}

    public static function using(PassphraseFactory $factory): self
    {
        return new self($factory);
    }

    public function words(int $words): self
    {
        return $this->with(words: $words);
    }

    /**
     * Draw from a different vocabulary for this chain only.
     *
     * The configured list (`word_list`, else the bundled EFF one) covers an application
     * with one vocabulary. This is for the chain that needs another -- a localised list
     * for one locale's users, a shorter one for a product with a reading-age constraint --
     * without rebinding the container for every other caller.
     *
     * The entropy figure follows the list given here, because it is computed from the
     * list actually drawn from rather than from the default.
     */
    public function wordList(WordList $words): self
    {
        return new self(
            new PassphraseFactory($words),
            $this->words,
            $this->separator,
            $this->capitalize,
            $this->appendNumber,
        );
    }

    public function separator(string $separator): self
    {
        return $this->with(separator: $separator);
    }

    public function capitalize(bool $capitalize = true): self
    {
        return $this->with(capitalize: $capitalize);
    }

    /**
     * Append one digit, for a composition rule that demands a number.
     *
     * It buys at most 3.3 bits and the recipe's entropy figure excludes it, because a
     * single trailing digit is ten guesses an attacker makes for free once the shape is
     * known. Reach for another word instead where the choice is yours.
     */
    public function appendNumber(bool $append = true): self
    {
        return $this->with(appendNumber: $append);
    }

    public function recipe(): PassphraseRecipe
    {
        return new PassphraseRecipe($this->words, $this->separator, $this->capitalize, $this->appendNumber);
    }

    public function generate(): string
    {
        return $this->factory->generate($this->recipe());
    }

    /** @return list<string> */
    public function generateMany(int $count): array
    {
        return $this->factory->generateMany($this->recipe(), $count);
    }

    /**
     * Entropy of this configuration in bits, against the loaded word list.
     *
     * Counts the word draws only — not capitalisation, not the appended digit. Both are
     * predictable transformations, and counting them would overstate exactly the options
     * people reach for to feel safer.
     */
    public function entropyBits(): float
    {
        return $this->recipe()->entropyBits($this->factory->wordList()->size());
    }

    private function with(
        ?int $words = null,
        ?string $separator = null,
        ?bool $capitalize = null,
        ?bool $appendNumber = null,
    ): self {
        return new self(
            $this->factory,
            $words ?? $this->words,
            $separator ?? $this->separator,
            $capitalize ?? $this->capitalize,
            $appendNumber ?? $this->appendNumber,
        );
    }
}
