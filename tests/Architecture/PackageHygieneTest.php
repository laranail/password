<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Hygiene: injected collaborators, no credential literals, providers in place
|--------------------------------------------------------------------------
*/

it('keeps the package classes off facades and service-locating helpers', function (): void {
    // A facade or a `config()` call inside a method is a hidden dependency: no signature
    // mentions it, no test can substitute it, and it ties a class to a booted framework.
    // It is also how the inert-config defect in the package this replaces stayed invisible
    // — the read was a helper call, so nothing could see which key it asked for.
    //
    // Two exemptions, both stated rather than silently globbed away:
    //
    //   Providers/      is the one place config and the Route facade belong. That is the
    //                   whole point of having one: everything else takes its collaborators
    //                   in a constructor.
    //   Eloquent/Concerns  holds the model trait. An Eloquent model is built by the
    //                   framework from a database row, so a trait on one has NO constructor
    //                   to inject into — which is why Laravel's own Notifiable and
    //                   SoftDeletes resolve the same way. It is kept to a single
    //                   passwordManager() method so there is exactly one place to look.
    // No exemptFiles: Providers/ is exempt by the guard's own rule, and the one trait
    // that cannot inject carries an inline @facade-call-exempt marker with its reason. An
    // exemption that travels with the line is one a reader of that line can see; a file
    // name in a test is one they cannot.
    $this->assertNoFacadeCallsIn(__DIR__ . '/../../src', minFiles: 40);
});

it('writes no credential literal into its own tests or fixtures', function (): void {
    // Secret scanners match on shape and on name, not on intent, so a fake under a
    // credential-shaped name is reported as readily as a real one — 27 of 28 GitGuardian
    // incidents across this org between 2026-08 and 2026-10 were exactly that, and each
    // still had to be inspected and closed by hand.
    $this->assertNoLiteralCredentialsIn(
        [__DIR__ . '/../../src', __DIR__ . '/../../tests', __DIR__ . '/../../config'],
        minFiles: 50,
    );
});

it('keeps every credential purpose to a single plain word', function (): void {
    $this->assertCredentialPurposesAreWordsIn(
        [__DIR__ . '/../../src', __DIR__ . '/../../tests'],
        minFiles: 50,
    );
});

it('puts every service provider in a Providers directory and namespace', function (): void {
    // Two separate facts, asserted separately: a provider at the root of src/ boots
    // perfectly well, which is exactly why nothing else would notice the drift, and a bad
    // move can leave the directory and the namespace disagreeing.
    $providers = glob(__DIR__ . '/../../src/**/*ServiceProvider.php') ?: [];
    $stray = glob(__DIR__ . '/../../src/*ServiceProvider.php') ?: [];

    expect($stray)->toBe([])
        ->and($providers)->toHaveCount(1);

    foreach ($providers as $path) {
        expect(dirname($path))->toEndWith('/Providers')
            ->and((string) file_get_contents($path))->toContain('namespace Simtabi\\Laranail\\Password\\Providers;');
    }
});

it('declares strict types in every source file', function (): void {
    $files = glob(__DIR__ . '/../../src/{,*/,*/*/,*/*/*/}*.php', GLOB_BRACE) ?: [];

    // The floor is what makes this a guard rather than a glob that stopped matching: a
    // sweep whose pattern breaks reports a clean tree instead of a broken search. Raise it
    // deliberately when the package grows.
    expect($files)->toHaveCount(50);

    // Collected, not asserted one at a time — a loop of individual expectations stops at
    // the first offender and names only that one. `toContain` also takes a VARIADIC list
    // of needles rather than a failure message, so passing the filename as a second
    // argument quietly asserts the file contains its own name.
    // Tokenised, not str_contains(). A commented-out `// declare(strict_types=1);` still
    // contains the string, so the substring check passed a file whose declaration did
    // nothing — caught by introducing exactly that defect and watching the guard stay
    // green. PHP also requires the declaration to be the FIRST statement, so the test is
    // whether it is active, not whether the text appears somewhere in the file.
    $offenders = array_values(array_filter($files, static function (string $path): bool {
        $tokens = PhpToken::tokenize((string) file_get_contents($path));

        foreach ($tokens as $i => $token) {
            if (! $token->is(T_DECLARE)) {
                continue;
            }

            $rest = implode('', array_map(
                static fn (PhpToken $t): string => $t->text,
                array_slice($tokens, $i, 8),
            ));

            if (preg_match('/declare\s*\(\s*strict_types\s*=\s*1\s*\)/', $rest) === 1) {
                return false;
            }
        }

        return true;
    }));

    expect($offenders)->toBe([]);
});

it('ships the wordlist attribution beside the wordlist itself', function (): void {
    // CC-BY requires the attribution to travel with the work. docs/ is export-ignored from
    // the Composer dist, so a notice kept only in docs/credits.md leaves the licensed file
    // shipping to every consumer with nothing attached -- which is what both of the retired
    // packages did, and what this guard exists to stop happening again.
    $root = dirname(__DIR__, 2);
    $notice = $root . '/resources/data/eff-large-wordlist.LICENSE';

    expect($notice)->toBeFile();

    $text = (string) file_get_contents($notice);

    // The four things the licence actually requires: the holder, the licence, where it came
    // from, and that it was changed.
    expect($text)
        ->toContain('Electronic Frontier Foundation')
        ->toContain('CC BY 3.0 US')
        ->toContain('https://www.eff.org/deeplinks/2018/08/dice-roll-your-passwords')
        ->toContain('MODIFICATIONS');

    // And it has to still be in the archive. An export-ignore on resources/ would strip the
    // notice and the wordlist together, which fails louder; one on the notice alone would
    // strip only the attribution, silently.
    $attributes = (string) file_get_contents($root . '/.gitattributes');

    foreach (preg_split('/\R/', $attributes) ?: [] as $line) {
        expect($line)->not->toMatch('/^\s*resources.*export-ignore/');
        expect($line)->not->toMatch('/eff-large-wordlist.*export-ignore/');
    }
});
