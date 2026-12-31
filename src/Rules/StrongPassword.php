<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Rules;

use Closure;
use SensitiveParameter;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy;
use Simtabi\Laranail\Password\Domain\Contracts\PasswordScorer;

/**
 * Refuses a password that scores below the policy's floor, or is shorter than its
 * minimum length.
 *
 * ```php
 * 'password' => ['required', 'confirmed', new StrongPassword()],
 * 'password' => ['required', (new StrongPassword())->atLeast(4)->against(['email', 'name'])],
 * ```
 *
 * **There is no early return for a non-string value, and that is the fix.** The rule this
 * replaces opened with `if (! is_string($value) || $value === '') { return; }`, which
 * passes — a rule that returns without calling `$fail` has accepted the value. So
 * `password[]=x` submitted as an array, or an empty string reaching a field with no
 * `required` beside it, satisfied the strength rule completely. Validation that cannot
 * fail is worse than no validation, because the rule's presence in the list is what stops
 * anyone looking.
 */
final class StrongPassword implements DataAwareRule, ValidationRule
{
    /** @var array<array-key, mixed> */
    private array $data = [];

    private ?int $minimumScore = null;

    private ?int $minimumLength = null;

    /** @var list<string> */
    private array $against = [];

    public function __construct(
        private readonly PasswordScorer $scorer,
        private readonly Translator $translator,
        private readonly PasswordPolicy $policy,
    ) {}

    /** Override the policy's score floor for this field only. */
    public function atLeast(int $score): self
    {
        $this->minimumScore = $score;

        return $this;
    }

    public function minimumLength(int $length): self
    {
        $this->minimumLength = $length;

        return $this;
    }

    /**
     * Other fields in this submission whose values an attacker would guess first — the
     * email and name on the same registration form.
     *
     * Scoring against them is what turns "Dana.Okonjo1990" from a score-3 password into
     * a score-0 one when the form also says the person is Dana Okonjo. The values are
     * read from the submitted data, which is safe in a way that reading a *user id* from
     * it is not: these are strings fed to a scorer, not keys used to load another
     * account's record.
     *
     * @param list<string> $fields
     */
    public function against(array $fields): self
    {
        $this->against = $fields;

        return $this;
    }

    /** @param array<array-key, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, #[SensitiveParameter] mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('laranail/password::validation.must_be_a_string')->translate();

            return;
        }

        $minimumLength = $this->minimumLength ?? $this->policy->minimumLength;

        if (mb_strlen($value) < $minimumLength) {
            $fail('laranail/password::validation.too_short')->translate(['min' => $minimumLength]);

            return;
        }

        $score = $this->scorer->score($value, $this->userInputs());

        if ($score->isAtLeast($this->minimumScore ?? $this->policy->minimumScore)) {
            return;
        }

        // The engine's own feedback where it gave any, so the person is told what is wrong
        // with this password rather than only that something is. Resolved through the
        // translated catalogue — the scorer never emits prose.
        $messages = $score->messages($this->translator);

        if ($messages === []) {
            $fail('laranail/password::validation.too_weak')->translate();

            return;
        }

        foreach ($messages as $message) {
            $fail($message);
        }
    }

    /** @return list<string> */
    private function userInputs(): array
    {
        $inputs = [];

        foreach ($this->against as $field) {
            $value = $this->data[$field] ?? null;

            if (is_string($value) && $value !== '') {
                $inputs[] = $value;
            }
        }

        return $inputs;
    }
}
