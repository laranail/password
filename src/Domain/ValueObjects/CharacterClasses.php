<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\ValueObjects;

/**
 * The character classes a generated password draws from.
 *
 * A flag enum rather than four booleans: four booleans have sixteen states, of which one
 * — all off — cannot generate anything, and nothing in a boolean signature stops a
 * caller reaching it. Here the empty set is rejected once, in the recipe, and the count
 * needed for "at least one of each" is a method rather than four `if`s at the call site.
 */
enum CharacterClasses: string
{
    case Lowercase = 'lowercase';
    case Uppercase = 'uppercase';
    case Digits = 'digits';
    case Symbols = 'symbols';

    /**
     * Characters a person cannot reliably tell apart when reading a password aloud or
     * off a screen — `0`/`O`, `1`/`l`/`I`, and the quote-like glyphs a terminal font
     * renders identically.
     *
     * Dropping them costs entropy per character, which `dropAmbiguous()` documents, and
     * buys a password that survives being read down a phone line.
     */
    public const string AMBIGUOUS = '0O1lI|`\'"{}[]()/\\';

    /**
     * The alphabet this class contributes.
     *
     * Symbols are the OWASP ASVS printable set minus the space, which survives neither a
     * copy-paste nor a trim. The ambiguous characters are removed by the recipe, not
     * here, so this stays the full alphabet and the filter stays one decision in one
     * place.
     */
    /**
     * The pool this class draws from.
     *
     * @return non-empty-string
     */
    public function alphabet(): string
    {
        return match ($this) {
            self::Lowercase => 'abcdefghijklmnopqrstuvwxyz',
            self::Uppercase => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
            self::Digits    => '0123456789',
            self::Symbols   => '!"#$%&\'()*+,-./:;<=>?@[\]^_`{|}~',
        };
    }
}
