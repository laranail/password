<?php

declare(strict_types=1);

use Simtabi\Laranail\Password\Facades\Password;
use Simtabi\Laranail\Password\Builders\PasswordBuilder;
use Simtabi\Laranail\Password\Domain\ValueObjects\WordList;
use Simtabi\Laranail\Password\Domain\Services\PasswordFactory;
use Simtabi\Laranail\Password\Domain\ValueObjects\CharacterClasses;
use Simtabi\Laranail\Password\Domain\Exceptions\InvalidPasswordRecipe;
use Simtabi\Laranail\Password\Domain\Exceptions\CouldNotGeneratePassword;

/**
 * A builder with no strength floor, for the tests about SHAPE rather than strength.
 *
 * `Password::make()` deliberately carries the policy's floor, so asking it for eight
 * characters is asking for something the policy refuses — see the length-to-score test
 * below, which is why.
 */
function bare(): PasswordBuilder
{
    return PasswordBuilder::using(app(PasswordFactory::class));
}

it('includes one character of every enabled class, every time', function (): void {
    // Run enough times that a probabilistic guarantee would fail. At length 16 over four
    // classes a uniform draw omits symbols about 1 run in 100, so 500 runs would catch a
    // generator that merely made each class LIKELY — which is the difference between
    // "include symbols" being a promise and being an average.
    for ($i = 0; $i < 500; $i++) {
        $generated = Password::make()->length(16)->generate();

        expect($generated)->toMatch('/[a-z]/')
            ->and($generated)->toMatch('/[A-Z]/')
            ->and($generated)->toMatch('/[0-9]/')
            ->and($generated)->toMatch('/[^a-zA-Z0-9]/');
    }
})->group('slow');

it('does not leave the seeded characters at the front', function (): void {
    // Without the shuffle every password would open with one lowercase, one uppercase, one
    // digit and one symbol in recipe order — a four-character crib on every password the
    // package ever issued. The assertion is that the first character is not always
    // lowercase across many draws.
    $firstIsLowercase = 0;

    for ($i = 0; $i < 200; $i++) {
        if (preg_match('/^[a-z]/', Password::make()->length(12)->generate()) === 1) {
            $firstIsLowercase++;
        }
    }

    // A shuffled 12-character password over four classes starts lowercase roughly 40% of
    // the time. An unshuffled one starts lowercase 100% of the time.
    expect($firstIsLowercase)->toBeLessThan(190);
});

it('generates at the requested length', function (): void {
    foreach ([8, 16, 32, 64, 128, 512] as $length) {
        expect(mb_strlen(bare()->length($length)->generate()))->toBe($length);
    }
});

it('pins how this engine scores a random password — by length alone', function (): void {
    // Measured 2026-12-14 against bjeavons/zxcvbn-php 1.4.2, 20 draws per length, every
    // draw identical: 6 -> 1, 8 -> 2, 10 -> 3, 12 -> 4, 16 -> 4. The engine estimates
    // bruteforce guesses from a FIXED cardinality rather than from the alphabet actually
    // used, so widening the character classes does not move the score and only length does.
    //
    // Three things downstream depend on this, which is why it is pinned rather than left
    // as folklore:
    //   - the policy's default minimum_length of 12 is the first length that scores 4;
    //   - 10 is the floor for the default minimum_score of 3, so `Password::make()`
    //     seeding its length at >= 16 is what keeps it from throwing;
    //   - a consumer who sets minimum_length to 8 and minimum_score to 3 has written a
    //     policy no generated password can satisfy, and the generator says so rather than
    //     returning something weaker.
    $scores = [];

    foreach ([6, 8, 10, 12, 16] as $length) {
        $scores[$length] = Password::score(bare()->length($length)->generate())->score;
    }

    expect($scores)->toBe([6 => 1, 8 => 2, 10 => 3, 12 => 4, 16 => 4]);
});

it('never repeats itself', function (): void {
    $generated = Password::make()->length(20)->generateMany(200);

    expect(array_unique($generated))->toHaveCount(200);
});

it('drops ambiguous characters when asked', function (): void {
    for ($i = 0; $i < 100; $i++) {
        expect(Password::make()->length(32)->dropAmbiguous()->generate())
            ->not->toMatch('/[0O1lI|`\'"{}\[\]()\/\\\\]/');
    }
});

it('builds immutably, so a shared base cannot be weakened from elsewhere', function (): void {
    // The defect this replaces: the old builders returned $this, so narrowing a shared base
    // mutated the base itself and every later caller silently got the narrower settings —
    // a strength regression with no diff to find it in.
    $base = Password::make()->length(32);

    $narrowed = $base->withoutSymbols()->length(8);

    expect($base->recipe()->length)->toBe(32)
        ->and($base->recipe()->classes)->toHaveCount(4)
        ->and($narrowed->recipe()->length)->toBe(8)
        ->and($narrowed->recipe()->classes)->toHaveCount(3)
        ->and($base)->not->toBe($narrowed);
});

it('refuses a recipe that cannot include every enabled class', function (): void {
    expect(fn (): string => bare()->length(3)->generate())
        ->toThrow(InvalidPasswordRecipe::class);
});

it('allows a short password once the classes are narrowed to match', function (): void {
    // The positive control for the refusal above, and the reason validation happens at
    // recipe() rather than at the setter: ->length(2) is legitimate for a single class, so
    // rejecting it eagerly would refuse a generatable password.
    expect(mb_strlen(bare()->length(4)->only(CharacterClasses::Lowercase)->generate()))->toBe(4);
});

it('throws rather than returning a weak password when the floor cannot be met', function (): void {
    // A RuntimeException, not an InvalidArgumentException: the arguments were accepted and
    // what failed is the outcome of running them. And it throws rather than quietly
    // returning the best of 64 draws, which would make ->atLeast() advice instead of a floor.
    expect(fn (): string => bare()->length(4)->only(CharacterClasses::Lowercase)->atLeast(4)->generate())
        ->toThrow(CouldNotGeneratePassword::class);
});

it('generates passwords its own strength rule accepts', function (): void {
    // The guarantee two separate packages could not make to each other, and the clearest
    // single reason the merge exists.
    $policy = Password::policy();

    for ($i = 0; $i < 50; $i++) {
        $generated = Password::make()->generate();

        expect(mb_strlen($generated))->toBeGreaterThanOrEqual($policy->minimumLength)
            ->and(Password::score($generated)->isAtLeast($policy->minimumScore))->toBeTrue();
    }
});

it('reads the bundled word list whole', function (): void {
    $words = app(WordList::class);

    // The EFF large list is 7,776 words — 6^5, one per five dice rolls. Asserting the exact
    // count, because a truncated or mis-parsed file still produces passphrases, just
    // weaker ones: at 1,000 words a six-word phrase carries 59.8 bits instead of 77.5.
    expect($words->size())->toBe(7776)
        ->and(round($words->bitsPerWord(), 2))->toBe(12.92)
        // [a-z-], not [a-z]: four entries are hyphenated — drop-down, felt-tip, t-shirt,
        // yo-yo. Which is also why a consumer must not split a phrase on the DEFAULT
        // separator to recover its words; the recipe takes any separator for that reason.
        ->and($words->words)->each->toMatch('/^[a-z-]+$/');
});

it('refuses a passphrase of fewer than four words', function (): void {
    // Three words from this list is 38.8 bits, inside reach of an offline attack on a fast
    // hash. A builder that accepts ->words(1) hands out a dictionary word and calls it a
    // passphrase.
    expect(fn (): string => Password::passphrase()->words(3)->generate())
        ->toThrow(InvalidPasswordRecipe::class);
});

it('generates a passphrase with the requested shape', function (): void {
    $phrase = Password::passphrase()->words(6)->separator('.')->capitalize()->generate();

    expect(explode('.', $phrase))->toHaveCount(6)
        ->and($phrase)->toMatch('/^[A-Z]/')
        ->and(round(Password::passphrase()->words(6)->entropyBits(), 1))->toBe(77.5);
});

it('excludes the appended digit from its entropy figure', function (): void {
    // Counting it would overstate exactly the option people reach for to feel safer: one
    // trailing digit is ten guesses an attacker makes for free once the shape is known.
    $plain = Password::passphrase()->words(5);
    $withNumber = $plain->appendNumber();

    expect($withNumber->entropyBits())->toBe($plain->entropyBits())
        ->and($withNumber->generate())->toMatch('/\d$/');
});

it('cannot have its words recovered by splitting on the default separator', function (): void {
    // Not a weakness, but a trap worth pinning: four list entries contain a hyphen, so a
    // consumer that splits on the default '-' to count or re-join words will occasionally
    // see one word too many. Documented in the recipes page, and the separator is
    // configurable precisely so a caller who needs to split can pick one that cannot occur.
    $words = app(WordList::class)->words;
    $hyphenated = array_values(array_filter($words, static fn (string $w): bool => str_contains($w, '-')));

    expect($hyphenated)->toBe(['drop-down', 'felt-tip', 't-shirt', 'yo-yo']);
});
