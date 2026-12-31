<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Simtabi\Laranail\Validation\FluentRule;
use Simtabi\Laranail\Password\Facades\Password;
use Simtabi\Laranail\Password\Tests\Fixtures\User;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Password\Domain\ValueObjects\WordList;
use Simtabi\Laranail\Password\Tenancy\ColumnTenantResolver;
use Simtabi\Laranail\Validation\Builder\Nodes\PasswordRule;
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Eloquent\Models\PasswordHistoryEntry;

/**
 * The surfaces the two retired packages shipped that this one has to keep.
 *
 * Each case here exists because the merge dropped it and the review found it: a capability
 * with no test is a capability the next refactor removes without anything going red.
 */
it('selects a tenant resolver from config, and gives it its column', function (): void {
    // ColumnTenantResolver takes a constructor argument, and a class name in config cannot
    // carry one -- so the provider has to pair the two. Without this an application naming
    // the resolver got one reading the default column whatever it configured.
    config()->set('laranail.password.tenancy', [
        'resolver'    => ColumnTenantResolver::class,
        'user_column' => 'org_ref',
    ]);

    $user = new User(['tenant_id' => 'ignored']);
    $user->setAttribute('org_ref', 'acme');

    expect(app(TenantResolver::class))->toBeInstanceOf(ColumnTenantResolver::class)
        ->and(app(TenantResolver::class)->currentTenantId($user))->toBe('acme');
});

it('stamps the configured tenant column onto a recorded change', function (): void {
    config()->set('laranail.password.tenancy', [
        'resolver'    => ColumnTenantResolver::class,
        'user_column' => 'tenant_id',
    ]);

    $user = User::query()->create([
        'name'      => 'Tenanted',
        'email'     => 'tenanted@example.test',
        'password'  => bcrypt('current'),
        'tenant_id' => 'acme',
    ]);

    Password::recordChange($user, HashedPassword::of(bcrypt('previous')), PasswordOrigin::Chosen, Keep::of(5));

    expect(PasswordHistoryEntry::query()->value('tenant_id'))->toBe('acme');
});

it('draws passphrases from a word list given for one chain only', function (): void {
    $words = WordList::of(array_map(static fn (int $i): string => "word{$i}", range(1, 1200)));

    $phrase = Password::passphrase()->wordList($words)->words(4)->generate();

    // Every drawn word comes from the list supplied, and the entropy figure follows it --
    // 1,200 words is 10.23 bits each against the bundled list's 12.92, so a figure that
    // still reported the default would be overstating this phrase by more than 10 bits.
    foreach (explode('-', $phrase) as $word) {
        expect($word)->toStartWith('word');
    }

    expect(Password::passphrase()->wordList($words)->words(4)->entropyBits())
        ->toBeGreaterThan(40.0)->toBeLessThan(41.5);
});

it('reads a word list named in config', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'laranail-words-');
    file_put_contents($path, implode("\n", array_map(static fn (int $i): string => "cfg{$i}", range(1, 1100))));

    config()->set('laranail.password.word_list', $path);
    app()->forgetInstance(WordList::class);
    app()->forgetInstance(Simtabi\Laranail\Password\Domain\Services\PassphraseFactory::class);

    expect(Password::passphrase()->words(4)->generate())->toStartWith('cfg');

    unlink($path);
});

it('prunes one account from the model', function (): void {
    $user = User::query()->create([
        'name'     => 'Pruner',
        'email'    => 'pruner@example.test',
        'password' => bcrypt('current'),
    ]);

    foreach (range(1, 6) as $n) {
        Password::recordChange($user, HashedPassword::of(bcrypt("old{$n}")), PasswordOrigin::Chosen, Keep::of(10));
    }

    expect(PasswordHistoryEntry::query()->count())->toBe(6)
        ->and($user->prunePasswordHistory(2))->toBe(4)
        ->and(PasswordHistoryEntry::query()->count())->toBe(2);
});

it('teaches laranail/validation both macros, and refuses through the chain', function (): void {
    // Both retired packages tested their own macro; the merged package registered both and
    // tested neither. A rename of atLeast() or keeping() would otherwise break the
    // documented integration with nothing going red.
    expect(PasswordRule::hasMacro('strength'))->toBeTrue()
        ->and(PasswordRule::hasMacro('notReused'))->toBeTrue();

    $rules = ['password' => [FluentRule::password(defaults: false)->strength(4)]];

    // @credential-literal-exempt: a deliberately weak input the strength rule must reject
    expect(Validator::make(['password' => 'password'], $rules)->passes())->toBeFalse()
        ->and(Validator::make(['password' => TestCredentials::password()], $rules)->passes())->toBeTrue();
})->skip(fn (): bool => ! class_exists(PasswordRule::class), 'laranail/validation needs PHP 8.5');

it('refuses a reused password through the fluent chain', function (): void {
    $user = User::query()->create([
        'name'     => 'Chain',
        'email'    => 'chain@example.test',
        'password' => bcrypt('current'),
    ]);

    $previous = TestCredentials::password('previous');

    Password::recordChange($user, HashedPassword::of(bcrypt($previous)), PasswordOrigin::Chosen, Keep::of(5));
    $this->actingAs($user);

    $rules = ['password' => [FluentRule::password(defaults: false)->notReused(5)]];

    expect(Validator::make(['password' => $previous], $rules)->passes())->toBeFalse()
        ->and(Validator::make(['password' => TestCredentials::password('fresh')], $rules)->passes())->toBeTrue();
})->skip(fn (): bool => ! class_exists(PasswordRule::class), 'laranail/validation needs PHP 8.5');

it('lets a signup form past the reuse rule, and still refuses without that flag', function (): void {
    // The retired package no-opped whenever nobody was authenticated, so a signup form
    // worked and a change-password form with an unset subject was silently unchecked. This
    // package refuses by default and takes the signup case explicitly, so both are right.
    $signup = ['password' => [FluentRule::password(defaults: false)->notReused(newAccount: true)]];

    expect(Validator::make(['password' => TestCredentials::password()], $signup)->passes())->toBeTrue();

    $change = ['password' => [FluentRule::password(defaults: false)->notReused()]];

    expect(fn (): bool => Validator::make(['password' => TestCredentials::password()], $change)->passes())
        ->toThrow(Simtabi\Laranail\Password\Domain\Exceptions\MissingPasswordSubject::class);
})->skip(fn (): bool => ! class_exists(PasswordRule::class), 'laranail/validation needs PHP 8.5');
