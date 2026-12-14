<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Exceptions;

use InvalidArgumentException;

/** A generation recipe that cannot produce anything, rejected where it is built. */
final class InvalidPasswordRecipe extends InvalidArgumentException implements PasswordException
{
    public static function lengthOutOfRange(int $given, int $min, int $max): self
    {
        return new self("A password length must be between {$min} and {$max}; {$given} given.");
    }

    public static function noCharacterClasses(): self
    {
        return new self('Every character class is disabled — there is nothing to generate from.');
    }

    public static function lengthBelowClassCount(int $length, int $classes): self
    {
        return new self("A length of {$length} cannot include all {$classes} enabled character classes.");
    }

    public static function wordCountOutOfRange(int $given, int $min, int $max): self
    {
        return new self("A passphrase needs between {$min} and {$max} words; {$given} given.");
    }

    public static function separatorTooLong(int $max): self
    {
        return new self("A passphrase separator of more than {$max} characters is noise.");
    }

    public static function scoreOutOfRange(int $given): self
    {
        return new self("Scores run 0–4; {$given} given.");
    }

    public static function batchOutOfRange(int $given, int $max): self
    {
        return new self("A batch must be between 1 and {$max}; {$given} given.");
    }

    public static function wordListTooSmall(int $given, int $minimum): self
    {
        return new self("A word list needs at least {$minimum} distinct words; {$given} given.");
    }

    public static function wordListUnreadable(string $path): self
    {
        return new self("The bundled word list could not be read at {$path}.");
    }
}
