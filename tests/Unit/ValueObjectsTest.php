<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Lang;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\ValueObjects\Score;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Password\Domain\ValueObjects\WordList;
use Simtabi\Laranail\Password\Domain\Exceptions\InvalidKeep;
use Simtabi\Laranail\Password\Domain\ValueObjects\FeedbackKey;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordSnapshot;
use Simtabi\Laranail\Password\Domain\Exceptions\InvalidHashedPassword;
use Simtabi\Laranail\Password\Domain\Exceptions\InvalidPasswordRecipe;

/*
|--------------------------------------------------------------------------
| Illegal states are unrepresentable
|--------------------------------------------------------------------------
|
| Each of these replaces a raw int, string or nullable that the two packages passed
| around, and each refusal below is a defect one of them shipped.
|
*/

describe('Keep', function (): void {
    it('refuses a negative count', function (): void {
        // The worst defect in the package this replaces: a negative keep reached a
        // `skip($keep)` on a descending query, which deleted the ENTIRE archive. The
        // reuse check then passed for every password the account had ever used, and
        // nothing reported it — the command exited 0 and said it had pruned.
        expect(fn (): Keep => Keep::of(-1))->toThrow(InvalidKeep::class);
    });

    it('refuses a count past its ceiling', function (): void {
        // Unbounded keep means unbounded hash verifications per submitted password, each
        // one deliberately slow — at bcrypt cost 12 that is roughly 250 ms apiece, so a
        // keep of 500 turns one form submission into two minutes of CPU. A ceiling makes
        // that a refusal at configuration time instead of a denial of service at runtime.
        expect(Keep::MAX)->toBe(100)
            ->and(fn (): Keep => Keep::of(Keep::MAX + 1))->toThrow(InvalidKeep::class);
    });

    it('accepts both ends of its range', function (): void {
        expect(Keep::of(0)->value)->toBe(0)
            ->and(Keep::of(Keep::MAX)->value)->toBe(Keep::MAX)
            ->and(Keep::none()->isNone())->toBeTrue();
    });

    it('refuses a non-numeric configured value instead of reading it as zero', function (): void {
        // `(int) 'five'` is 0, which is a valid keep — so a typo in config would silently
        // switch the archive off and look like a deliberate setting.
        expect(fn (): Keep => Keep::fromMixed('five', Keep::of(5)))->toThrow(InvalidKeep::class);
    });

    it('falls back when the value is absent, not when it is wrong', function (): void {
        expect(Keep::fromMixed(null, Keep::of(5))->value)->toBe(5)
            ->and(Keep::fromMixed('7', Keep::of(5))->value)->toBe(7)
            ->and(Keep::fromMixed(3, Keep::of(5))->value)->toBe(3);
    });
});

describe('HashedPassword', function (): void {
    it('refuses an empty hash', function (): void {
        // An empty string is what a missing column reads as, and `password_verify('x', '')`
        // returns false — so an empty hash quietly means "this account has no password
        // anyone can match", which is a different statement from "no password is recorded".
        expect(fn (): HashedPassword => HashedPassword::of(''))->toThrow(InvalidHashedPassword::class);
    });

    it('distinguishes absent from empty', function (): void {
        expect(HashedPassword::ofNullable(null))->toBeNull();
    });

    it('compares in constant time', function (): void {
        $hash = password_hash(TestCredentials::password('compare'), PASSWORD_BCRYPT, ['cost' => 4]);

        expect(HashedPassword::of($hash)->equals(HashedPassword::of($hash)))->toBeTrue()
            ->and(HashedPassword::of($hash)->equals(HashedPassword::of($hash . 'x')))->toBeFalse();
    });

    it('cannot be cast to a string', function (): void {
        // Deliberate. Without __toString() a hash cannot reach a log line, an exception
        // message or a JSON body through interpolation — the reader has to ask for ->hash,
        // which is a decision rather than an accident.
        expect((new ReflectionClass(HashedPassword::class))->hasMethod('__toString'))->toBeFalse();
    });
});

describe('Score', function (): void {
    it('holds only the engine range', function (): void {
        expect(Score::MINIMUM)->toBe(0)
            ->and(Score::MAXIMUM)->toBe(4);
    });

    it('answers whether it clears a floor', function (): void {
        $score = new Score(3, FeedbackKey::WarningStraightRow);

        expect($score->isAtLeast(3))->toBeTrue()
            ->and($score->isAtLeast(4))->toBeFalse();
    });
});

describe('FeedbackKey', function (): void {
    it('namespaces every translation key to the package', function (): void {
        // 28 keys land in the host's flat translation registry. A bare `messages.too_short`
        // is one `mergeConfigFrom` away from an application's own file winning, and the
        // loser's strings simply render as their own key.
        foreach (FeedbackKey::cases() as $key) {
            expect($key->translationKey())->toStartWith('laranail/password::messages.');
        }

        expect(FeedbackKey::cases())->toHaveCount(28);
    });

    it('has a translation for every case', function (): void {
        // The guard against a half-filled language file: Score::messages() DROPS a key with
        // no translation rather than rendering `laranail/password::messages.warning.x` at a
        // user, so a missing string is invisible at runtime and only a test sees it.
        $missing = [];

        foreach (FeedbackKey::cases() as $key) {
            if (! Lang::has($key->translationKey())) {
                $missing[] = $key->value;
            }
        }

        expect($missing)->toBe([]);
    });
});

describe('PasswordSnapshot', function (): void {
    it('is never null', function (): void {
        // Replaces a `?bool` that had three readings — true, false, and "the column is not
        // there" — which is how a missing row came to mean "password is current".
        expect(PasswordSnapshot::empty()->known())->toBeFalse()
            ->and(PasswordSnapshot::empty()->chosen())->toBeFalse()
            ->and(PasswordSnapshot::empty()->changeRequired())->toBeFalse();
    });

    it('reports an unknown date as not stale', function (): void {
        expect(PasswordSnapshot::empty()->olderThan(new DateInterval('P1D')))->toBeFalse();
    });

    it('measures age against an injected now', function (): void {
        $snapshot = new PasswordSnapshot(
            setAt: CarbonImmutable::parse('2026-01-01 00:00:00'),
            origin: PasswordOrigin::Chosen,
        );

        expect($snapshot->olderThan(new DateInterval('P30D'), CarbonImmutable::parse('2026-01-15 00:00:00')))->toBeFalse()
            ->and($snapshot->olderThan(new DateInterval('P30D'), CarbonImmutable::parse('2026-03-01 00:00:00')))->toBeTrue();
    });
});

describe('WordList', function (): void {
    it('refuses a list too small to carry a passphrase', function (): void {
        // 1,024 words is 10 bits each: six words is 60 bits, the floor at which a
        // passphrase is worth generating at all. A 200-word list reads as working and
        // produces phrases a wordlist attack finishes.
        expect(fn (): WordList => WordList::of(['one', 'two', 'three']))
            ->toThrow(InvalidPasswordRecipe::class);
    });

    it('deduplicates, so entropy per word is what it claims', function (): void {
        // A duplicated word is drawn twice as often, and the bits-per-word figure computed
        // from the raw count overstates the result.
        $words = array_map(static fn (int $i): string => 'word' . $i, range(1, 2048));
        $list = WordList::of([...$words, ...array_slice($words, 0, 500)]);

        expect($list->size())->toBe(2048)
            ->and(round($list->bitsPerWord(), 2))->toBe(11.0);
    });
});
