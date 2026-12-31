<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Rules;

use Closure;
use SensitiveParameter;
use Throwable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy;
use Simtabi\Laranail\Password\Domain\Services\ReuseChecker;
use Simtabi\Laranail\Password\Domain\Policy\UnreadableHistory;
use Simtabi\Laranail\Password\Domain\Exceptions\MissingPasswordSubject;

/**
 * Refuses a password the account has used before — its current one included.
 *
 * ```php
 * 'password' => ['required', app(UnusedPassword::class)->for($user)],          // reset
 * 'password' => ['required', app(UnusedPassword::class)],                      // signed in
 * 'password' => ['required', app(UnusedPassword::class)->forNewAccount()],     // registration
 * ```
 *
 * Resolved from the container, never constructed: it takes a reuse checker, an auth factory
 * and the shared policy. Each resolution is a fresh instance, so `->for()` on one rule cannot
 * leak into another in the same request.
 *
 * **The account is never read from the submitted data, and that is the fix.** The rule
 * this replaces resolved its subject with
 * `$model::query()->find($this->data[$this->userField] ?? null)` — a user id taken
 * straight from the request. Anyone could submit somebody else's id and learn, from
 * whether validation passed, whether a password was in **that** account's history. That
 * is a free oracle over other people's password histories, reachable from an
 * unauthenticated reset form, and it reports nothing while it is being used.
 *
 * So the subject comes from exactly two places: the authenticated user, or an explicit
 * `->for()`. There is no third, and no field name to configure.
 */
final class UnusedPassword implements ValidationRule
{
    private ?Authenticatable $user = null;

    private ?string $guardName = null;

    private bool $newAccount = false;

    private ?Keep $keep = null;

    public function __construct(
        private readonly ReuseChecker $reuse,
        private readonly AuthFactory $auth,
        private readonly PasswordPolicy $policy,
    ) {}

    /** Check against this account — a reset flow's own user, from its token. */
    public function for(Authenticatable $user): self
    {
        $this->user = $user;
        $this->guardName = null;

        return $this;
    }

    /**
     * There is genuinely no account yet, so nothing can have been reused.
     *
     * Explicit, so a registration form's pass is a decision in the code rather than the
     * same silence a mis-wired reset form would produce.
     */
    public function forNewAccount(): self
    {
        $this->newAccount = true;

        return $this;
    }

    /** Override the policy's keep-N for this field only. */
    public function keeping(Keep|int $keep): self
    {
        $this->keep = $keep instanceof Keep ? $keep : Keep::of($keep);

        return $this;
    }

    /**
     * Check against a named guard's user rather than the default one. The user is read when the
     * value is validated, and nobody signed in on that guard is an error, never a reason to
     * check the default guard's account instead.
     */
    public function guard(string $guard): self
    {
        $this->user = null;
        $this->guardName = $guard;

        return $this;
    }

    public function validate(string $attribute, #[SensitiveParameter] mixed $value, Closure $fail): void
    {
        if ($this->newAccount) {
            return;
        }

        // No early return for a non-string: a rule that returns without calling $fail has
        // accepted the value, so `password[]=x` used to satisfy this rule outright.
        if (! is_string($value)) {
            $fail('laranail/password::validation.must_be_a_string')->translate();

            return;
        }

        $user = $this->user ?? $this->auth->guard($this->guardName)->user();

        if (! $user instanceof Authenticatable) {
            throw MissingPasswordSubject::forReuseCheck();
        }

        try {
            $used = $this->reuse->usedBefore($user, $value, $this->keep ?? $this->policy->keep);
        } catch (Throwable $exception) {
            // Neither branch lets the exception reach the user as a 500. A 500 is not one of
            // the two answers this rule can give, and it tells whoever is submitting that the
            // reuse check did not run.
            if ($this->policy->unreadableHistory === UnreadableHistory::Allow) {
                report($exception);

                return;
            }

            $fail('laranail/password::validation.unavailable')->translate();

            return;
        }

        if ($used) {
            $fail('laranail/password::validation.already_used')->translate();
        }
    }
}
