# Swap the scoring engine

Replace zxcvbn with another scorer, without changing anything that reads a score.

```php
interface PasswordScorer
{
    public function score(string $password): Score;
}
```

Everything that scores a password — the rule, the generator's floor, the meter, the check
command — takes that contract. Nothing takes the engine.

## Check this first

**Your replacement's thresholds must mean the same thing.** `minimum_score: 3` is interpreted by
whatever is bound, so an engine whose 3 is stricter or looser silently changes the policy for
every password in the application. Score the same sample of passwords through both and compare
before you swap, rather than after someone cannot register.

Read [scoring](../tools/scoring.md) for what the bundled engine's numbers actually mean — under
it, a random password's score is a function of length alone, and `minimum_length: 12` is derived
from that.

## Bind it

```php
use Simtabi\Laranail\Password\Domain\Contracts\PasswordScorer;
use Simtabi\Laranail\Password\Domain\ValueObjects\FeedbackKey;
use Simtabi\Laranail\Password\Domain\ValueObjects\Score;

final readonly class HibpScorer implements PasswordScorer
{
    public function __construct(private PasswordScorer $inner, private BreachList $breaches) {}

    public function score(string $password): Score
    {
        $score = $this->inner->score($password);

        if ($this->breaches->contains($password)) {
            // WarningCommon, not a new case: a leaked password IS a known password, which the
            // catalogue already has a key and a translation for. Reach for a new case only when
            // the finding genuinely is new — see the Feedback section below.
            return new Score(0, FeedbackKey::WarningCommon, $score->suggestions);
        }

        return $score;
    }
}
```

```php
$this->app->singleton(
    PasswordScorer::class,
    fn ($app): PasswordScorer => new HibpScorer(
        $app->make(ZxcvbnScorer::class),
        $app->make(BreachList::class),
    ),
);
```

`singleton` if your scorer holds nothing request-specific; `scoped` if it does.

## Decorating is usually what you want

The example above wraps rather than replaces, which keeps zxcvbn's pattern detection and adds a
check it cannot make. A breach list answers "has this password leaked"; zxcvbn answers "is this
password's shape predictable". They are different questions and both are worth asking.

If your scorer calls a network service, that is a dependency on every password submission —
cache it, fail open rather than closed, and make sure a timeout does not become a sign-in outage.
An outage should read as *unavailable*, never as *this password is fine*.

## Feedback

`FeedbackKey` defines all 28 cases the catalogue knows, including ones this engine cannot
produce, so a new engine usually needs no new enum cases. If yours emits something genuinely new,
add the case and its translation together — `Score::messages()` **drops** a key with no
translation rather than rendering the key at a user, so a missing string is invisible at runtime.

## In tests

```php
$this->app->instance(PasswordScorer::class, new NullScorer);
```

`NullScorer` returns the maximum for everything, which switches strength checking off entirely.
Bind it deliberately and never in production — a test harness that binds it by default makes
every assertion about the rule pass while the rule does nothing.

---
[← Docs index](../../README.md#documentation)
