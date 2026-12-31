<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Scorers;

use ZxcvbnPhp\Zxcvbn;
use SensitiveParameter;
use Simtabi\Laranail\Password\Domain\ValueObjects\Score;
use Simtabi\Laranail\Password\Domain\Contracts\PasswordScorer;
use Simtabi\Laranail\Password\Domain\ValueObjects\FeedbackKey;

/**
 * The default scorer, over bjeavons/zxcvbn-php.
 *
 * Its one job beyond delegation is the brittle part, isolated here: bjeavons emits
 * hardcoded English prose rather than keys, so this class maps every string it can
 * produce onto {@see FeedbackKey}. Everything downstream is key-based, so a bjeavons
 * update that rewords a string fails this package's mapping guard in CI instead of
 * leaking English past the translated catalogue.
 *
 * Two things are injected that the version this replaces reached for, and both were
 * defects rather than style:
 *
 * - **The engine.** It was `new Zxcvbn()` per call, and that constructor loads and
 *   builds the ranked frequency dictionaries — roughly 30,000 entries across English
 *   words, surnames and common passwords — on every single score. A strength meter
 *   endpoint rebuilt them on each keystroke.
 * - **The configured user inputs.** They were read with the `config()` helper inside the
 *   scoring method, which is a hidden dependency that no test can substitute and no
 *   signature mentions, and which ties a domain-shaped class to a booted framework.
 */
final readonly class ZxcvbnScorer implements PasswordScorer
{
    /** Every warning string bjeavons can emit, to the canonical key. */
    public const array WARNINGS = [
        'Straight rows of keys are easy to guess'                               => FeedbackKey::WarningStraightRow,
        'Short keyboard patterns are easy to guess'                             => FeedbackKey::WarningKeyPattern,
        'Repeats like "aaa" are easy to guess'                                  => FeedbackKey::WarningSimpleRepeat,
        'Repeats like "abcabcabc" are only slightly harder to guess than "abc"' => FeedbackKey::WarningExtendedRepeat,
        'Sequences like abc or 6543 are easy to guess'                          => FeedbackKey::WarningSequences,
        'Recent years are easy to guess'                                        => FeedbackKey::WarningRecentYears,
        'Dates are often easy to guess'                                         => FeedbackKey::WarningDates,
        'This is a top-10 common password'                                      => FeedbackKey::WarningTopTen,
        'This is a top-100 common password'                                     => FeedbackKey::WarningTopHundred,
        'This is a very common password'                                        => FeedbackKey::WarningCommon,
        'This is similar to a commonly used password'                           => FeedbackKey::WarningSimilarToCommon,
        'A word by itself is easy to guess'                                     => FeedbackKey::WarningWordByItself,
        'Names and surnames by themselves are easy to guess'                    => FeedbackKey::WarningNamesByThemselves,
        'Common names and surnames are easy to guess'                           => FeedbackKey::WarningCommonNames,
    ];

    /** Every suggestion string bjeavons can emit, to the canonical key. */
    public const array SUGGESTIONS = [
        "Predictable substitutions like '@' instead of 'a' don't help very much" => FeedbackKey::SuggestionL33t,
        "Reversed words aren't much harder to guess"                             => FeedbackKey::SuggestionReverseWords,
        'All-uppercase is almost as easy to guess as all-lowercase'              => FeedbackKey::SuggestionAllUppercase,
        "Capitalization doesn't help very much"                                  => FeedbackKey::SuggestionCapitalization,
        'Avoid dates and years that are associated with you'                     => FeedbackKey::SuggestionDates,
        'Avoid recent years'                                                     => FeedbackKey::SuggestionRecentYears,
        'Avoid years that are associated with you'                               => FeedbackKey::SuggestionAssociatedYears,
        'Avoid sequences'                                                        => FeedbackKey::SuggestionSequences,
        'Avoid repeated words and characters'                                    => FeedbackKey::SuggestionRepeated,
        'Use a longer keyboard pattern with more turns'                          => FeedbackKey::SuggestionLongerKeyboardPattern,
        'Add another word or two. Uncommon words are better.'                    => FeedbackKey::SuggestionAnotherWord,
        'Use a few words, avoid common phrases'                                  => FeedbackKey::SuggestionUseWords,
        'No need for symbols, digits, or uppercase letters'                      => FeedbackKey::SuggestionNoNeed,
    ];

    /**
     * The engine's work grows with the square of the length, so only this much is scored.
     *
     * The cap is a denial-of-service guard: the meter endpoint and the validation rule both
     * reach here with whatever was submitted, unauthenticated. At 4096 characters, the limit
     * this had before, one request ran for many minutes.
     *
     * A prefix is scored no higher than the whole, so cutting can only make the verdict stricter.
     */
    private const int MAX_SCORED_LENGTH = 100;

    /**
     * The engine also runs a whole dictionary pass for every way of reading the substitution
     * characters (`@` for a, `|` for i or l), and those multiply. The input ends before the
     * character that would take the count past this.
     */
    private const int MAX_SUBSTITUTION_READINGS = 16;

    /** The letters each substitution character can stand for, as the engine reads them. */
    private const array SUBSTITUTIONS = [
        '4' => 'a', '@' => 'a', '8' => 'b', '(' => 'c', '{' => 'c', '[' => 'c', '<' => 'c',
        '3' => 'e', '6' => 'g', '9' => 'g', '1' => 'il', '!' => 'i', '|' => 'il', '7' => 'lt',
        '0' => 'o', '$' => 's', '5' => 's', '+' => 't', '%' => 'x', '2' => 'z',
    ];

    /**
     * @param list<string> $userInputs Site-wide values an attacker guesses first — the
     *                                 application's own name, its domain. Per-account
     *                                 values are passed per call, because they belong to
     *                                 the request and not to the container.
     */
    public function __construct(
        private Zxcvbn $zxcvbn,
        private array $userInputs = [],
    ) {}

    public function score(#[SensitiveParameter] string $password, array $userInputs = []): Score
    {
        $result = $this->zxcvbn->passwordStrength(
            $this->bounded($password),
            [...$this->userInputs, ...array_values(array_filter($userInputs, is_string(...)))],
        );

        $feedback = $result['feedback'] ?? [];
        $warning = is_array($feedback) ? ($feedback['warning'] ?? '') : '';
        $rawSuggestions = is_array($feedback) ? ($feedback['suggestions'] ?? []) : [];
        $score = $result['score'] ?? 0;
        $guesses = $result['guesses'] ?? null;

        return new Score(
            score: is_int($score) ? $score : 0,
            warning: is_string($warning) ? (self::WARNINGS[$warning] ?? null) : null,
            suggestions: $this->keyed(is_array($rawSuggestions) ? $rawSuggestions : []),
            guessesLog10: is_numeric($guesses) && (float) $guesses > 0 ? log10((float) $guesses) : null,
        );
    }

    private function bounded(#[SensitiveParameter] string $password): string
    {
        $perLetter = [];
        $seen = [];
        $scored = '';

        foreach (mb_str_split(mb_substr($password, 0, self::MAX_SCORED_LENGTH)) as $character) {
            if (isset(self::SUBSTITUTIONS[$character]) && ! isset($seen[$character])) {
                $next = $perLetter;

                foreach (str_split(self::SUBSTITUTIONS[$character]) as $letter) {
                    $next[$letter] = ($next[$letter] ?? 0) + 1;
                }

                if (array_product($next) > self::MAX_SUBSTITUTION_READINGS) {
                    break;
                }

                $perLetter = $next;
                $seen[$character] = true;
            }

            $scored .= $character;
        }

        return $scored;
    }

    /**
     * @param array<array-key, mixed> $suggestions
     *
     * @return list<FeedbackKey>
     */
    private function keyed(array $suggestions): array
    {
        $keys = [];

        foreach ($suggestions as $suggestion) {
            $key = is_string($suggestion) ? (self::SUGGESTIONS[$suggestion] ?? null) : null;

            if ($key instanceof FeedbackKey && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
