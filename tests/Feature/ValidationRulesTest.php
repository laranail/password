<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Simtabi\Laranail\Password\Facades\Password;
use Illuminate\Contracts\Validation\DataAwareRule;
use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Rules\StrongPassword;
use Simtabi\Laranail\Password\Rules\UnusedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy;
use Simtabi\Laranail\Password\Domain\Policy\UnreadableHistory;
use Simtabi\Laranail\Password\Domain\Contracts\HistoryRepository;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Domain\Exceptions\MissingPasswordSubject;
use Simtabi\Laranail\Password\Tests\Fixtures\ThrowingHistoryRepository;

/*
|--------------------------------------------------------------------------
| The two bypasses, and the oracle
|--------------------------------------------------------------------------
|
| Both rules in the packages this replaces opened with
| `if (! is_string($value) || $value === '') { return; }`. A rule that returns without
| calling $fail has ACCEPTED the value, so `password[]=x` satisfied them outright — and a
| rule that cannot fail is worse than no rule, because its presence in the list is what
| stops anyone looking.
|
| The reuse rule had a third, worse one: it resolved its subject with
| `$model::query()->find($this->data[$this->userField])` — a user id taken straight from
| the request. Anyone could submit somebody else's id and learn from the validation result
| whether a password was in THAT account's history, from an unauthenticated reset form.
|
*/

/** @param array<string, mixed> $extra */
function validate(mixed $value, object $rule, array $extra = []): bool
{
    return Validator::make(['password' => $value, ...$extra], ['password' => [$rule]])->passes();
}

it('fails the strength rule on a non-string, rather than accepting it', function (): void {
    expect(validate(['array', 'smuggled'], app(StrongPassword::class)))->toBeFalse()
        ->and(validate(null, app(StrongPassword::class)))->toBeFalse()
        ->and(validate(12345678901234, app(StrongPassword::class)))->toBeFalse();
});

it('leaves an empty or absent value to the required rule, as the framework does', function (): void {
    // Measured, not assumed: Laravel's validator skips a non-implicit rule for an empty or
    // absent value, so `''` never reaches this rule's validate() at all. That is the
    // framework's contract and it holds for Laravel's own Password rule too — presence is
    // `required`'s job, and making this rule implicit would break `nullable` for every
    // consumer who uses it.
    //
    // This is pinned rather than left unstated because it looks like the bypass above and
    // is not one: the bypass was a rule that RECEIVED a value and accepted it.
    expect(validate('', app(StrongPassword::class)))->toBeTrue()
        ->and(Validator::make([], ['password' => ['required', app(StrongPassword::class)]])->passes())->toBeFalse()
        ->and(Validator::make(['password' => ''], ['password' => ['required', app(StrongPassword::class)]])->passes())->toBeFalse();
});

it('accepts a strong password', function (): void {
    // The positive control. Without it a rule that refused everything would satisfy every
    // assertion above while being completely broken.
    expect(validate(Password::make()->length(24)->generate(), app(StrongPassword::class)))->toBeTrue();
});

it('scores against other fields on the same form', function (): void {
    $email = 'dana.okonjo@example.test';

    // Strong with no context; worthless once the form says it is this person's email.
    expect(validate($email, app(StrongPassword::class)))->toBeTrue()
        ->and(validate($email, app(StrongPassword::class)->against(['email']), ['email' => $email]))->toBeFalse();
});

it('pins how far the default engine takes user inputs — exact matches only', function (): void {
    // Measured 2026-12-14 against bjeavons/zxcvbn-php 1.4.2: supplying a user input
    // penalises a password that MATCHES it, and does not decompose it into tokens. With
    // 'dana.okonjo@example.test' and 'Dana Okonjo' supplied, the email itself drops 4 -> 0
    // while 'danaokonjo2026', 'Dana.Okonjo!' and 'DanaOkonjo1994x' all stay at 4.
    //
    // Pinned because ->against() reads as though it would catch the second group, a
    // consumer will reasonably expect that, and the docs say plainly that it does not.
    // zxcvbn-ts tokenises; this engine does not. If a future release starts to, this test
    // goes red and the documented limitation gets revisited rather than quietly outliving
    // the engine it described.
    $scorer = app(Simtabi\Laranail\Password\Domain\Contracts\PasswordScorer::class);
    $inputs = ['dana.okonjo@example.test', 'Dana Okonjo'];

    expect($scorer->score('dana.okonjo@example.test', $inputs)->score)->toBe(0)
        ->and($scorer->score('danaokonjo2026', $inputs)->score)->toBe(4)
        ->and($scorer->score('DanaOkonjo1994x', $inputs)->score)->toBe(4);
});

it('fails the reuse rule on a non-string, rather than accepting it', function (): void {
    $user = User::query()->create(['name' => 'R', 'email' => 'r@example.test', 'password' => bcrypt('current')]);

    expect(validate(['array'], app(UnusedPassword::class)->for($user)))->toBeFalse();
});

it('refuses a password the account has used before', function (): void {
    $previous = TestCredentials::password('previous');
    $user = User::query()->create(['name' => 'U', 'email' => 'u@example.test', 'password' => bcrypt('current')]);

    Password::recordChange($user, HashedPassword::of(bcrypt($previous)), PasswordOrigin::Chosen, Keep::of(5));

    expect(validate($previous, app(UnusedPassword::class)->for($user)->keeping(5)))->toBeFalse()
        ->and(validate(TestCredentials::password('unused'), app(UnusedPassword::class)->for($user)->keeping(5)))->toBeTrue();
});

it('refuses the password currently in force even with no archive kept', function (): void {
    $user = User::query()->create(['name' => 'C', 'email' => 'c@example.test', 'password' => bcrypt($current = TestCredentials::password('current'))]);

    // keep-0 means "remember no archive", not "let people re-submit the password they
    // already have". A change form that accepts the password in force has changed nothing.
    expect(validate($current, app(UnusedPassword::class)->for($user)->keeping(0)))->toBeFalse();
});

it('cannot read the account from the submitted data at all', function (): void {
    // The structural fact, asserted instead of probed. `UnusedPassword` does not implement
    // DataAwareRule, so Laravel never hands it the payload and there is no `$this->data`
    // for a future edit to reach into — a stronger guarantee than any behavioural test,
    // because it holds for inputs nobody thought to submit.
    //
    // Found by probing: a defect that read a `user_id` out of the payload left the
    // behavioural test below GREEN, because the property it would have read does not
    // exist. That test proves the rule REFUSES rather than silently passing; this one
    // proves it could not have been pointed at another account in the first place.
    // Reflection rather than is_subclass_of() on a literal: PHPStan resolves that
    // statically and reports the call as already decided, so the assertion reads as dead
    // code to the analyser while still being the fact worth pinning.
    $reuse = new ReflectionClass(UnusedPassword::class);

    expect($reuse->implementsInterface(DataAwareRule::class))->toBeFalse()
        ->and($reuse->hasProperty('data'))->toBeFalse();

    // StrongPassword is the deliberate contrast: it DOES take the payload, because scoring
    // a password against the name and email on the same form is the point. It never reads
    // an account from it — it reads strings to score against.
    expect((new ReflectionClass(StrongPassword::class))->implementsInterface(DataAwareRule::class))->toBeTrue();
});

it('never reads the account from the submitted data', function (): void {
    $victim = User::query()->create(['name' => 'V', 'email' => 'v@example.test', 'password' => bcrypt('x')]);
    $secret = TestCredentials::password('victim');

    Password::recordChange($victim, HashedPassword::of(bcrypt($secret)), PasswordOrigin::Chosen, Keep::of(5));

    // The oracle, attempted. Every field name the old rule could have been configured
    // with is submitted alongside the victim's key. The rule must not consult any of them
    // — and with nobody authenticated it must refuse to guess rather than pick one up.
    $attempt = fn (): bool => Validator::make(
        [
            'password' => $secret,
            'user_id'  => $victim->getKey(),
            'id'       => $victim->getKey(),
            'user'     => $victim->getKey(),
            'email'    => $victim->email,
        ],
        ['password' => [app(UnusedPassword::class)]],
    )->passes();

    expect($attempt)->toThrow(MissingPasswordSubject::class);
});

it('passes for a registration form, where there is no account yet', function (): void {
    expect(validate(TestCredentials::password('newaccount'), app(UnusedPassword::class)->forNewAccount()))->toBeTrue();
});

it('checks the signed-in account when no subject is given', function (): void {
    $user = User::query()->create(['name' => 'S', 'email' => 's@example.test', 'password' => bcrypt('x')]);
    $previous = TestCredentials::password('signedin');

    Password::recordChange($user, HashedPassword::of(bcrypt($previous)), PasswordOrigin::Chosen, Keep::of(5));
    $this->actingAs($user);

    expect(validate($previous, app(UnusedPassword::class)->keeping(5)))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| An unreadable archive is answered, not thrown
|--------------------------------------------------------------------------
|
| Restored from the package this replaces, which made it an explicit decision: a password
| change is a security operation, so an archive that cannot be read refuses the change
| rather than waving it through. `degrade` is the opt-out, for an install where an
| unreachable archive must not block a reset.
|
| The merge had dropped both branches, so the exception escaped as a 500 -- which is
| neither answer, and tells whoever is submitting that the check did not run.
|
*/

it('refuses the change when the archive cannot be read', function (): void {
    // keep must be non-zero or the archive is never read: inArchive() short-circuits on
    // Keep::none(), so with the default keep of 0 nothing would throw and this test would
    // pass for the wrong reason.
    config()->set('laranail.password.policy.keep', 5);
    app()->instance(HistoryRepository::class, new ThrowingHistoryRepository);

    $user = User::query()->create(['name' => 'X', 'email' => 'unreadable@example.test', 'password' => bcrypt('current')]);

    $validator = Validator::make(
        ['password' => TestCredentials::password('typed')],
        ['password' => [app(UnusedPassword::class)->for($user)]],
    );

    expect($validator->passes())->toBeFalse()
        ->and($validator->errors()->first('password'))->toContain('cannot be checked');
});

it('lets the change through when the install opts into degrading', function (): void {
    // Set through config, not by binding a policy: this is the path a consumer actually
    // uses, so it tests the provider's reading of the key as well as the rule's branch.
    // Password::usePolicy() would not do -- the rule resolves PasswordPolicy from the
    // container itself, so a policy set on the manager never reaches it.
    config()->set('laranail.password.policy.keep', 5);
    config()->set('laranail.password.on_store_error', 'degrade');
    app()->instance(HistoryRepository::class, new ThrowingHistoryRepository);

    $user = User::query()->create(['name' => 'Y', 'email' => 'degrade@example.test', 'password' => bcrypt('current')]);

    // Passing means the rule called $fail zero times against an archive that throws on
    // every read. Its companion above is the control: same repository, same keep, and it
    // must fail -- otherwise both would pass for want of the archive being touched at all.
    expect(validate(TestCredentials::password('typed'), app(UnusedPassword::class)->for($user)))->toBeTrue();
});

it('reads an unrecognised setting as the safe branch', function (): void {
    // A typo must not resolve to "let it through". fromConfig() falls back to Refuse,
    // so the configured behaviour is never silently inverted.
    expect(UnreadableHistory::fromConfig('degrade'))->toBe(UnreadableHistory::Allow)
        ->and(UnreadableHistory::fromConfig('fail'))->toBe(UnreadableHistory::Refuse)
        ->and(UnreadableHistory::fromConfig('Degrade'))->toBe(UnreadableHistory::Refuse)
        ->and(UnreadableHistory::fromConfig(null))->toBe(UnreadableHistory::Refuse)
        ->and(UnreadableHistory::fromConfig(['degrade']))->toBe(UnreadableHistory::Refuse);
});
