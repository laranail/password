<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password;

use DateInterval;
use SensitiveParameter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Builders\PasswordBuilder;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\ValueObjects\Score;
use Simtabi\Laranail\Password\Builders\PassphraseBuilder;
use Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy;
use Simtabi\Laranail\Password\Domain\Services\ReuseChecker;
use Simtabi\Laranail\Password\Domain\Contracts\PasswordScorer;
use Simtabi\Laranail\Password\Domain\Services\PasswordFactory;
use Simtabi\Laranail\Password\Domain\Contracts\StateRepository;
use Simtabi\Laranail\Password\Domain\Services\PassphraseFactory;
use Simtabi\Laranail\Password\Domain\Contracts\HistoryRepository;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordSnapshot;
use Simtabi\Laranail\Password\Domain\Services\PasswordChangeRecorder;

/**
 * The package's front door — generation, scoring, reuse and per-account state behind one
 * object, with the configured policy as the default for every one of them.
 *
 * This is what the merge is for. Strength and history were two packages with two
 * configuration files, so "our password policy" was two independent lookups that could
 * disagree, and a caller wanting both had to know which package owned which half. Here
 * the policy is one value and every method below reads it.
 *
 * It delegates and holds nothing. Each method hands off to the domain service that does
 * the work, so the useful seams stay the contracts rather than this class — a consumer
 * replacing the scorer or the repositories does not replace this.
 */
final class PasswordManager
{
    public function __construct(
        private readonly PasswordFactory $passwords,
        private readonly PassphraseFactory $passphrases,
        private readonly PasswordScorer $scorer,
        private readonly ReuseChecker $reuse,
        private readonly PasswordChangeRecorder $recorder,
        private readonly HistoryRepository $history,
        private readonly StateRepository $state,
        private PasswordPolicy $policy,
        private readonly ?Container $container = null,
    ) {}

    /**
     * A password builder seeded with the policy's own floors.
     *
     * So `Password::make()->generate()` produces a password the package's own validation
     * rule accepts, which is the one guarantee a generator in a policy package has to
     * make and the thing two separate packages could not promise each other.
     */
    public function make(): PasswordBuilder
    {
        return PasswordBuilder::using($this->passwords)
            ->length(max($this->policy->minimumLength, 16))
            ->atLeast($this->policy->minimumScore);
    }

    public function passphrase(): PassphraseBuilder
    {
        return PassphraseBuilder::using($this->passphrases);
    }

    /** @param list<string> $userInputs Per-account values an attacker guesses first. */
    public function score(#[SensitiveParameter] string $password, array $userInputs = []): Score
    {
        return $this->scorer->score($password, $userInputs);
    }

    public function policy(): PasswordPolicy
    {
        return $this->policy;
    }

    /**
     * Replace the policy for the rest of this request or job, for the validation rules too.
     *
     * For a consumer whose policy comes from somewhere config cannot reach — a database
     * row, a licence tier. Process-lifetime, so never call it with anything derived from
     * the current request: under Octane and on a queue worker that value would outlive
     * the request it came from and apply to the next one. Narrow per call site with the
     * policy's own `with*()` methods instead, which return a copy.
     */
    public function usePolicy(PasswordPolicy $policy): void
    {
        $this->policy = $policy;

        // The rules resolve the policy from the container, not from this object.
        $this->container?->instance(PasswordPolicy::class, $policy);
    }

    /** Whether the account has used this password before — its current one included. */
    public function usedBefore(
        Authenticatable $user,
        #[SensitiveParameter]
        string $candidate,
        ?Keep $keep = null,
    ): bool {
        return $this->reuse->usedBefore($user, $candidate, $keep ?? $this->policy->keep);
    }

    /** Never null: an account with no state row reads as {@see PasswordSnapshot::empty()}. */
    public function snapshot(Authenticatable $user): PasswordSnapshot
    {
        return $this->state->snapshot($user);
    }

    /**
     * Record a password change: archive the outgoing hash, prune, update the state —
     * one transaction.
     *
     * @param HashedPassword|null $outgoing The hash being replaced; null for an account's
     *                                      first password.
     */
    public function recordChange(
        Authenticatable $user,
        ?HashedPassword $outgoing,
        PasswordOrigin $origin = PasswordOrigin::Chosen,
        ?Keep $keep = null,
        ?CarbonImmutable $at = null,
    ): void {
        $this->recorder->record($user, $outgoing, $origin, $keep ?? $this->policy->keep, $at);
    }

    public function requireChange(Authenticatable $user, ?string $reason = null): void
    {
        $this->state->requireChange($user, $reason);
    }

    public function clearChangeRequirement(Authenticatable $user): void
    {
        $this->state->clearChangeRequirement($user);
    }

    /** Whether the account must change its password — forced, or past the policy's maximum age. */
    public function changeRequired(Authenticatable $user): bool
    {
        $snapshot = $this->snapshot($user);

        if ($snapshot->changeRequired()) {
            return true;
        }

        $maximumAge = $this->policy->maximumAge;

        return $maximumAge instanceof DateInterval
            && $snapshot->olderThan($maximumAge);
    }

    /** Drop every row this package holds for an account. For deletion, or an erasure request. */
    public function forget(Authenticatable $user): void
    {
        $this->recorder->forget($user);
    }

    /** Drop an account's archived hashes and keep its state, a forced change included. */
    public function forgetHistory(Authenticatable $user): void
    {
        $this->history->forget($user);
    }

    public function prune(Authenticatable $user, ?Keep $keep = null): int
    {
        return $this->history->prune($user, $keep ?? $this->policy->keep);
    }

    /**
     * When this account's remembered passwords were replaced, newest first.
     *
     * For an account page or an audit. It returns dates, never hashes — the archive is
     * readable as a timeline without being readable as a list of passwords, which is the
     * only shape of this question worth answering.
     *
     * @return list<CarbonImmutable>
     */
    public function changedAt(Authenticatable $user, ?Keep $keep = null): array
    {
        return $this->history->changedAt($user, $keep ?? $this->policy->keep);
    }
}
