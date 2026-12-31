<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Simtabi\Laranail\Password\Facades\Password;
use Illuminate\Contracts\Translation\Translator;
use Simtabi\Laranail\Password\PasswordManager;
use Simtabi\Laranail\Password\Http\MeterController;
use Simtabi\Laranail\Password\Domain\ValueObjects\Score;
use Simtabi\Laranail\Password\Domain\Contracts\PasswordScorer;

/**
 * The meter's `context` comes from whoever is calling it, so it is bounded before it is scored against.
 */
it('bounds the context a caller can hand the meter', function (): void {
    $scorer = new class implements PasswordScorer
    {
        /** @var list<string> */
        public array $inputs = [];

        public function score(string $password, array $userInputs = []): Score
        {
            $this->inputs = $userInputs;

            return new Score(0);
        }
    };
    app()->instance(PasswordScorer::class, $scorer);
    app()->forgetInstance(PasswordManager::class);

    $request = Request::create('/', 'POST', [
        'password' => bin2hex(random_bytes(8)),
        'context'  => array_fill(0, 500, str_repeat('a', 5000)),
    ]);

    (new MeterController)($request, app(PasswordManager::class), app(Translator::class));

    expect(count($scorer->inputs))->toBeLessThanOrEqual(10)->toBeGreaterThan(0)
        ->and(max(array_map(mb_strlen(...), $scorer->inputs)))->toBeLessThanOrEqual(256);
});
