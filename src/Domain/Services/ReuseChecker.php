<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Services;

use RuntimeException;
use SensitiveParameter;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\Contracts\HistoryRepository;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;

/**
 * Answers whether an account has used a candidate password before.
 *
 * **This is the package's most expensive call, and the cost is the design.** A password
 * hash is salted per entry, so there is no way to ask "is this one of these hashes"
 * except to verify the candidate against each of them in turn, at the application's own
 * cost factor — roughly 250 ms each at bcrypt cost 12. {@see Keep::MAX} is what bounds
 * it: 100 archived entries plus the current password is 101 verifications, and the
 * package documents rate-limiting the routes that reach here. Without that ceiling a
 * reuse check is a denial-of-service primitive aimed at the application that enabled it.
 *
 * The current password is checked first — it is one verification, it is the match people
 * actually attempt, and finding it there avoids touching the archive at all.
 */
final readonly class ReuseChecker
{
    public function __construct(
        private Hasher $hasher,
        private HistoryRepository $history,
    ) {}

    /**
     * Whether the candidate is the account's current password, or one of the newest
     * $keep it has moved away from.
     *
     * The current password is refused even under {@see Keep::none()}. Zero means "keep no
     * archive", not "allow setting the same password again" — and a change form that
     * accepts the password already in force has not changed anything, whatever the policy
     * says about history.
     */
    public function usedBefore(
        Authenticatable $user,
        #[SensitiveParameter]
        string $candidate,
        Keep $keep,
    ): bool {
        if ($candidate === '') {
            return false;
        }

        // A hasher set to verify the algorithm throws on a hash an earlier configuration made.
        // That must not stop the archive from being compared, nor read as "never used".
        try {
            $current = $this->matchesCurrent($user, $candidate);
        } catch (RuntimeException $exception) {
            if ($this->inArchive($user, $candidate, $keep)) {
                return true;
            }

            throw $exception;
        }

        return $current || $this->inArchive($user, $candidate, $keep);
    }

    /** Whether the candidate is the password currently in force. One verification. */
    public function matchesCurrent(Authenticatable $user, #[SensitiveParameter] string $candidate): bool
    {
        $current = HashedPassword::ofNullable($user->getAuthPassword());

        if (! $current instanceof HashedPassword || $candidate === '') {
            return false;
        }

        return $this->hasher->check($candidate, $current->value);
    }

    /**
     * Whether the candidate is among the newest $keep archived hashes.
     *
     * Runs every verification rather than returning on the first match: a reuse check
     * that short-circuits leaks how far down the archive the match was through its own
     * response time, which is a free oracle on the account's password history. The cost
     * is already bounded by $keep, so there is nothing to gain by stopping early.
     */
    public function inArchive(
        Authenticatable $user,
        #[SensitiveParameter]
        string $candidate,
        Keep $keep,
    ): bool {
        if ($keep->isNone() || $candidate === '') {
            return false;
        }

        $used = false;
        $unreadable = null;

        foreach ($this->history->recent($user, $keep) as $hash) {
            try {
                if ($this->hasher->check($candidate, $hash->value)) {
                    $used = true;
                }
            } catch (RuntimeException $exception) {
                $unreadable = $exception;
            }
        }

        // With no match found, an entry that could not be compared leaves the answer unknown.
        if (! $used && $unreadable instanceof RuntimeException) {
            throw $unreadable;
        }

        return $used;
    }
}
