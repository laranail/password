<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Builders;

use Simtabi\Laranail\Password\Domain\Services\PasswordFactory;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordRecipe;
use Simtabi\Laranail\Password\Domain\ValueObjects\CharacterClasses;

/**
 * Fluent, **immutable** builder for a random password.
 *
 * ```php
 * $password = Password::make()->length(20)->dropAmbiguous()->atLeast(4)->generate();
 * ```
 *
 * Every method returns a new builder. The builders this replaces returned `$this`, which
 * reads identically and behaves differently in the one place it matters: a shared base
 * configuration. `$base = Password::make()->length(32);` followed by
 * `$base->withoutSymbols()` mutated `$base` itself, so the next caller of the "base"
 * silently got no symbols — a strength regression with no diff to find it in, because the
 * code that caused it is correct-looking chaining somewhere else entirely.
 *
 * Nothing is validated until {@see recipe()}, which is the single place every rule about
 * a generatable password lives. So `->length(2)` is accepted and `->generate()` is what
 * refuses it: validating a length eagerly would reject `->length(2)->onlyLowercase()`,
 * which is a perfectly generatable two-character password.
 */
final readonly class PasswordBuilder
{
    /**
     * @param list<CharacterClasses> $classes Not non-empty: `->without()` can empty the set,
     *                                        and validation is deliberately deferred to
     *                                        recipe() so a narrowing chain stays writable in
     *                                        any order. The recipe is what refuses an empty set.
     */
    private function __construct(
        private PasswordFactory $factory,
        private int $length = 16,
        private array $classes = [
            CharacterClasses::Lowercase,
            CharacterClasses::Uppercase,
            CharacterClasses::Digits,
            CharacterClasses::Symbols,
        ],
        private bool $dropAmbiguous = false,
        private int $minimumScore = 0,
    ) {}

    public static function using(PasswordFactory $factory): self
    {
        return new self($factory);
    }

    public function length(int $length): self
    {
        return $this->with(length: $length);
    }

    /** Draw only from the classes given, replacing the current set. */
    public function only(CharacterClasses ...$classes): self
    {
        return $this->with(classes: array_values($classes));
    }

    public function without(CharacterClasses ...$classes): self
    {
        $kept = array_values(array_filter(
            $this->classes,
            static fn (CharacterClasses $class): bool => ! in_array($class, $classes, true),
        ));

        return $this->with(classes: $kept);
    }

    public function withoutSymbols(): self
    {
        return $this->without(CharacterClasses::Symbols);
    }

    public function withoutDigits(): self
    {
        return $this->without(CharacterClasses::Digits);
    }

    public function withoutUppercase(): self
    {
        return $this->without(CharacterClasses::Uppercase);
    }

    /** Letters and digits only — for a value that has to survive a URL or a shell. */
    public function alphanumeric(): self
    {
        return $this->only(
            CharacterClasses::Lowercase,
            CharacterClasses::Uppercase,
            CharacterClasses::Digits,
        );
    }

    /**
     * Drop characters a person cannot tell apart on screen or over a phone — `0`/`O`,
     * `1`/`l`/`I`, and the quote-like glyphs.
     *
     * Costs about 0.3 bits per character against the full set; worth it for a password
     * someone has to read out, and not worth it for one going straight into a vault.
     */
    public function dropAmbiguous(bool $drop = true): self
    {
        return $this->with(dropAmbiguous: $drop);
    }

    /**
     * Refuse to return a password scoring below $score (zxcvbn 0–4).
     *
     * Draw-and-rescore, so a floor the recipe cannot reach is an exception rather than a
     * weaker password — see {@see PasswordFactory::generate()}.
     */
    public function atLeast(int $score): self
    {
        return $this->with(minimumScore: $score);
    }

    /** The validated recipe, for inspecting or asserting a configuration without drawing from it. */
    public function recipe(): PasswordRecipe
    {
        return new PasswordRecipe(
            $this->length,
            $this->classes,
            $this->dropAmbiguous,
            $this->minimumScore,
        );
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

    /** @param list<CharacterClasses>|null $classes */
    private function with(
        ?int $length = null,
        ?array $classes = null,
        ?bool $dropAmbiguous = null,
        ?int $minimumScore = null,
    ): self {
        return new self(
            $this->factory,
            $length ?? $this->length,
            $classes ?? $this->classes,
            $dropAmbiguous ?? $this->dropAmbiguous,
            $minimumScore ?? $this->minimumScore,
        );
    }
}
