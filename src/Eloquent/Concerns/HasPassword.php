<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Eloquent\Concerns;

use SensitiveParameter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\PasswordManager;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Eloquent\Models\PasswordStateRecord;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordSnapshot;
use Simtabi\Laranail\Password\Eloquent\Models\PasswordHistoryEntry;

/**
 * Adds password history and state to an authenticatable model.
 *
 * ```php
 * final class User extends Authenticatable
 * {
 *     use HasPassword;
 * }
 * ```
 *
 * Reading is free after the first call: the snapshot is memoised on the instance, where
 * the trait this replaces re-queried on every accessor — `passwordSetAt()`,
 * `hasChosenPassword()` and `passwordChangeRequired()` were three queries for three facts
 * that live in one row, so a list of fifty accounts asking all three made 150 queries
 * instead of 50.
 *
 * The memo's lifetime is the model instance, which is request- or job-scoped, so it
 * cannot outlive the request it was read in. Writes clear it.
 *
 * @phpstan-require-extends \Illuminate\Database\Eloquent\Model
 *
 * @phpstan-require-implements \Illuminate\Contracts\Auth\Authenticatable
 */
trait HasPassword
{
    private ?PasswordSnapshot $passwordSnapshotMemo = null;

    /**
     * Purge this account's rows when the model is deleted.
     *
     * Both tables are morphs, which cannot cascade, so without this an account's archived
     * hashes outlive the account — and a new account that happens to reuse the key
     * inherits them.
     *
     * Registered on `deleted`, which fires for a soft delete too. A soft-deleted account can
     * be restored, so only its hashes go then, and its state stays: deactivating and restoring
     * an account must not lift a forced password change. A force delete removes both.
     */
    public static function bootHasPassword(): void
    {
        static::deleted(function (self $model): void {
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                $model->passwordManager()->forgetHistory($model);

                return;
            }

            $model->passwordManager()->forget($model);
        });
    }

    /**
     * Every archived hash for this account, newest first.
     *
     * @return MorphMany<PasswordHistoryEntry, $this>
     */
    public function passwordHistory(): MorphMany
    {
        return $this->morphMany(PasswordHistoryEntry::class, 'user')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * The one state row, if the account has one.
     *
     * @return MorphOne<PasswordStateRecord, $this>
     */
    public function passwordState(): MorphOne
    {
        return $this->morphOne(PasswordStateRecord::class, 'user');
    }

    /** Every password fact in one value. Never null; memoised per instance. */
    public function passwordSnapshot(): PasswordSnapshot
    {
        return $this->passwordSnapshotMemo ??= $this->passwordManager()->snapshot($this);
    }

    /** Drop the memo, so the next read goes to the database. */
    public function refreshPasswordSnapshot(): static
    {
        $this->passwordSnapshotMemo = null;

        return $this;
    }

    /**
     * When this account's remembered passwords were replaced, newest first.
     *
     * Dates, never hashes. An account page can say "you last changed your password on …"
     * and list the previous changes without the archive becoming readable as passwords.
     *
     * @return list<CarbonImmutable>
     */
    public function passwordChangedAt(?Keep $keep = null): array
    {
        return $this->passwordManager()->changedAt($this, $keep);
    }

    public function passwordSetAt(): ?CarbonImmutable
    {
        return $this->passwordSnapshot()->setAt;
    }

    /** Whether the account holder chose the current password, rather than it being generated. */
    public function hasChosenPassword(): bool
    {
        return $this->passwordSnapshot()->chosen();
    }

    /** Whether a change is outstanding — forced, or the policy's maximum age passed. */
    public function passwordChangeRequired(): bool
    {
        return $this->passwordManager()->changeRequired($this);
    }

    /** Whether this account has used this password before, its current one included. */
    public function hasUsedPassword(#[SensitiveParameter] string $candidate, Keep|int|null $keep = null): bool
    {
        return $this->passwordManager()->usedBefore(
            $this,
            $candidate,
            is_int($keep) ? Keep::of($keep) : $keep,
        );
    }

    /**
     * Record that this account's password changed — archive the outgoing hash, prune,
     * and update the state, in one transaction.
     *
     * Call it **after** the new password is saved, passing the hash being replaced. The
     * trait does not hook `updated` to do this itself: an automatic recorder has to guess
     * which attribute is the password and when a change is a change, and the guess is
     * wrong for every application that hashes somewhere unusual. One explicit call at the
     * place that changed the password is both shorter and correct.
     */
    public function recordPasswordChange(
        ?HashedPassword $outgoing,
        PasswordOrigin $origin = PasswordOrigin::Chosen,
        Keep|int|null $keep = null,
    ): static {
        $this->passwordManager()->recordChange(
            $this,
            $outgoing,
            $origin,
            is_int($keep) ? Keep::of($keep) : $keep,
        );

        return $this->refreshPasswordSnapshot();
    }

    /** Force a password change at next sign-in. */
    public function requirePasswordChange(?string $reason = null): static
    {
        $this->passwordManager()->requireChange($this, $reason);

        return $this->refreshPasswordSnapshot();
    }

    public function clearPasswordChangeRequirement(): static
    {
        $this->passwordManager()->clearChangeRequirement($this);

        return $this->refreshPasswordSnapshot();
    }

    /**
     * Drop everything but the newest $keep archived passwords for this account.
     *
     * Recording a change prunes already, so this is for after a policy change: an
     * application that lowered `keep` from 10 to 5 has accounts holding ten rows until
     * each one next changes their password. `laranail::password.prune` sweeps the whole
     * estate; this is the one-account form.
     *
     * @return int The number of rows removed.
     */
    public function prunePasswordHistory(Keep|int|null $keep = null): int
    {
        return $this->passwordManager()->prune(
            $this,
            is_int($keep) ? Keep::of($keep) : $keep,
        );
    }

    /**
     * The one service-location call in this package, and the only one it can be.
     *
     * An Eloquent model is constructed by the framework from a database row, so a trait on
     * one has no constructor to inject into — which is why Laravel's own `Notifiable` and
     * `SoftDeletes` resolve the same way. Kept to a single method so there is exactly one
     * place to look, and `src/Eloquent/Concerns` is the stated exemption in this package's
     * facade-call guard rather than a gap in it.
     */
    private function passwordManager(): PasswordManager
    {
        // The marker has to sit on the call's own line or the one directly above it:
        // FacadeCalls::exempt() inspects exactly those two.
        // @facade-call-exempt: a model has no constructor to inject into; see above.
        return app(PasswordManager::class);
    }
}
