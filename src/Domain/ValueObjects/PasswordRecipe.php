<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\ValueObjects;

use Simtabi\Laranail\Password\Domain\Exceptions\InvalidPasswordRecipe;

/**
 * A validated instruction for generating one random password.
 *
 * Every rule about what can be generated is checked here, in the constructor, so the
 * generator itself has no validation in it and cannot be handed a recipe that cannot be
 * satisfied. The builder is the fluent way to reach this; this is the thing that is
 * actually true.
 *
 * @param int<1, 4096> $length
 */
final readonly class PasswordRecipe
{
    public const int MIN_LENGTH = 4;

    public const int MAX_LENGTH = 4096;

    /** Past this, a draw-and-rescore loop is not going to find one. */
    public const int MAX_ATTEMPTS = 64;

    /**
     * The classes to draw from, guaranteed non-empty once construction returns.
     *
     * Declared rather than promoted, because a promoted property is assigned before the
     * constructor body runs — so it would have to carry the parameter's type, and the
     * whole point of the guard below is that the parameter is the WIDER of the two. The
     * caller holding a possibly-empty list is exactly who needs the check.
     *
     * @var non-empty-list<CharacterClasses>
     */
    public array $classes;

    /** @param list<CharacterClasses> $classes */
    public function __construct(
        public int $length,
        array $classes,
        public bool $dropAmbiguous = false,
        public int $minimumScore = 0,
    ) {
        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw InvalidPasswordRecipe::lengthOutOfRange($length, self::MIN_LENGTH, self::MAX_LENGTH);
        }

        if ($classes === []) {
            throw InvalidPasswordRecipe::noCharacterClasses();
        }

        $this->classes = $classes;

        if ($minimumScore < Score::MINIMUM || $minimumScore > Score::MAXIMUM) {
            throw InvalidPasswordRecipe::scoreOutOfRange($minimumScore);
        }

        // Every enabled class is guaranteed to appear in the output, so a length below
        // the class count is a recipe that contradicts itself. Caught here rather than in
        // the generator, where it used to surface as a silently dropped class.
        if ($length < count($classes)) {
            throw InvalidPasswordRecipe::lengthBelowClassCount($length, count($classes));
        }
    }

    /** The default: everything on, nothing dropped, no strength floor. */
    public static function default(int $length = 16): self
    {
        return new self($length, CharacterClasses::cases());
    }

    /**
     * The pool to draw from, with the ambiguous characters removed if asked.
     *
     * @return non-empty-string
     */
    public function alphabet(): string
    {
        $alphabet = '';

        foreach ($this->classes as $class) {
            $alphabet .= $this->filter($class->alphabet());
        }

        // Unreachable in practice — every class keeps characters under the ambiguous
        // filter — but the generator's signature promises a non-empty pool and a future
        // class could be entirely ambiguous.
        return $alphabet === '' ? $this->classes[0]->alphabet() : $alphabet;
    }

    /**
     * The per-class pools, in recipe order, used to seed one character of each before
     * the rest of the length is drawn freely.
     *
     * @return non-empty-list<non-empty-string>
     */
    public function classAlphabets(): array
    {
        $pools = [];

        foreach ($this->classes as $class) {
            $filtered = $this->filter($class->alphabet());
            $pools[] = $filtered === '' ? $class->alphabet() : $filtered;
        }

        return $pools;
    }

    public function wantsScoring(): bool
    {
        return $this->minimumScore > Score::MINIMUM;
    }

    private function filter(string $alphabet): string
    {
        if (! $this->dropAmbiguous) {
            return $alphabet;
        }

        $kept = '';

        foreach (str_split($alphabet) as $character) {
            if (! str_contains(CharacterClasses::AMBIGUOUS, $character)) {
                $kept .= $character;
            }
        }

        return $kept;
    }
}
