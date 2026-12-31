<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Http;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Simtabi\Laranail\Password\PasswordManager;
use Illuminate\Contracts\Translation\Translator;

/**
 * Scores a password for a live strength meter.
 *
 * Off unless `laranail.password.meter.enabled` says otherwise, and registered behind a
 * throttle the provider applies whatever the configured middleware list says. Both are
 * deliberate: this is an endpoint that takes a password in a request body and runs a
 * CPU-bound scorer over it, so leaving it on by default would hand every application a
 * compute amplifier and a place passwords travel to be judged rather than used.
 *
 * It returns the score and the translated feedback, and **never the password**. Not
 * echoed, not included in a validation error, not logged — a meter response that quoted
 * the submitted value back would put live passwords into every proxy log between here and
 * the browser.
 */
final readonly class MeterController
{
    public function __invoke(Request $request, PasswordManager $password, Translator $translator): JsonResponse
    {
        $candidate = $request->input('password');

        if (! is_string($candidate)) {
            return new JsonResponse(['message' => 'A password is required.'], 422);
        }

        $score = $password->score($candidate, $this->context($request));
        $policy = $password->policy();

        return new JsonResponse([
            'score'      => $score->score,
            'minimum'    => $policy->minimumScore,
            'acceptable' => $score->isAtLeast($policy->minimumScore)
                && mb_strlen($candidate) >= $policy->minimumLength,
            'feedback' => $score->messages($translator),
        ]);
    }

    /**
     * Per-request scoring context — the email or name on the same form, so the meter
     * agrees with the validation rule about "Dana.Okonjo1990".
     *
     * Only strings, and only from an explicit `context` key. Passing the whole request
     * would feed the scorer the password itself, the CSRF token and whatever else the
     * form carried.
     *
     * @return list<string>
     */
    private function context(Request $request): array
    {
        $context = $request->input('context');

        if (! is_array($context)) {
            return [];
        }

        $strings = array_values(array_filter(
            $context,
            static fn (mixed $value): bool => is_string($value) && $value !== '',
        ));

        // The caller chooses these, and each one becomes another dictionary the engine searches.
        return array_map(
            static fn (string $value): string => mb_substr($value, 0, 256),
            array_slice($strings, 0, 10),
        );
    }
}
