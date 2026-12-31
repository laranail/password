# Scoring

The zxcvbn engine behind the `PasswordScorer` contract, its feedback, and what it cannot see.

```php
use Simtabi\Laranail\Password\Facades\Password;

$score = Password::score('correct horse battery staple');

$score->score;          // 0..4
$score->warning;        // ?FeedbackKey
$score->suggestions;    // list<FeedbackKey>
$score->isAtLeast(3);
$score->messages(app('translator'));   // translated strings, ready to show
```

## The engine

`bjeavons/zxcvbn-php` `^1.4`, bound to the `PasswordScorer` contract as a singleton — building
the matcher set is the expensive part, and the package it replaces constructed a fresh `Zxcvbn`
on every single call.

Its configured `user_inputs` are read **once**, while the provider boots, and injected into the
scorer. The old implementation called `config()` inside the scoring method, which is both a
hidden dependency and a per-call read of a value that cannot change mid-request.

## Only the start of a long password is scored\n\nThe engine's work grows with the square of the length and with every combination of substitution characters, and it runs on unauthenticated forms. So it is handed at most the first 100 characters, and fewer where the substitution characters (`@`, `4`, `|`, `1` and the rest) could be read in more than 16 ways. A prefix never scores above the whole, so this can only make a verdict stricter: a long password that opens with something weak is refused, and one that packs many different symbols into its first dozen characters may be scored on those alone.\n\n## Score depends on length, not on the alphabet

Measured 2026-12-14 against `bjeavons/zxcvbn-php` 1.4.2, 20 random draws per length, every draw
identical:

| Length | Score |
|---|---|
| 6 | 1 |
| 8 | 2 |
| 10 | 3 |
| 12 | 4 |
| 16 | 4 |

The engine estimates brute-force guesses from a **fixed cardinality** rather than from the
alphabet actually used, so widening the character classes does not move the score and only
length does. The package pins that in a test, because three things depend on it — see
[configuration](../configuration.md) for which, and why `minimum_length: 8` with
`minimum_score: 3` is a policy no generated password can satisfy.

## User inputs are matched exactly, and only exactly

`->against(['name', 'email'])` reads as though it penalises anything built out of those fields.
It does not. Measured on the same version, with `dana.okonjo@example.test` supplied as a user
input:

| Candidate | Score |
|---|---|
| `dana.okonjo@example.test` | 0 |
| `danaokonjo2026` | 4 |
| `Dana.Okonjo!` | 4 |
| `Okonjo.Dana.1994` | 4 |
| `example.test-dana` | 4 |

This engine does not tokenise the inputs it is given; `zxcvbn-ts` does. A test pins the
limitation, so a future release that starts tokenising turns that test red and this paragraph
gets revisited rather than quietly outliving the engine it describes.

If you need to refuse a password derived from an account's own details, add an explicit rule —
do not infer that this one covers it.

## Feedback keys

The engine emits hardcoded English. Showing it to an account holder in a localised application
means shipping an English string your translators never see, so the scorer maps each phrase onto
a `FeedbackKey` — 15 warnings and 13 suggestions, 28 cases — and each case names a translation
key under `laranail/password::messages.`.

```php
FeedbackKey::WarningStraightRow->translationKey();
// laranail/password::messages.warning.straightRow
```

`Score::messages()` translates them, and **drops a key with no translation** rather than
rendering `laranail/password::messages.warning.x` at a user. That is the right runtime
behaviour and it makes a half-filled language file invisible, so a test asserts a translation
exists for all 28.

The catalogue defines every case even where this engine cannot produce one, so swapping the
engine does not mean adding enum cases.

## Swapping the engine

`PasswordScorer` is the seam:

```php
interface PasswordScorer
{
    public function score(string $password): Score;
}
```

Bind your own in a provider. [Swap the scoring engine](../recipes/swap-the-scoring-engine.md)
has the recipe, including the one thing to check first — that your replacement's score
thresholds mean the same thing, because the policy's `minimum_score` is interpreted by whatever
is bound.

`NullScorer` exists for tests and is never bound in production. It returns the maximum for
everything, so binding it switches off strength checking entirely while every assertion about
the rule keeps passing.

## Length guard

The scorer refuses to score past 4,096 characters. zxcvbn's matchers are superlinear in the
length of the input, so an unbounded endpoint accepting a megabyte of text is a denial of
service with no authentication required.

---
[← Docs index](../../README.md#documentation)
