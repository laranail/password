<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Policy;

use DateInterval;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\ValueObjects\Score;
use Simtabi\Laranail\Password\Domain\Exceptions\InvalidPasswordRecipe;

/**
 * One account's password policy: how strong, how long, how many previous passwords are
 * refused, and how long the current one may stand.
 *
 * This is the object the merge exists to produce. Strength and reuse were two packages
 * with two config files and two sets of defaults, so "our password policy" was not
 * anything a consumer could hold, pass to a job, or assert against — it was two
 * independent lookups that could disagree. Here it is one immutable value, and the
 * validation rules, the generators and the expiry check all read the same one.
 *
 * Immutable with `with*()` returning clones, so a policy can be narrowed for one call
 * site — a stricter floor for administrators — without the broadened copy leaking back
 * into the container's shared instance.
 */
final readonly class PasswordPolicy
{
    /**
     * @param int $minimumScore zxcvbn 0–4. 3 ("safely unguessable", 10^8 guesses) is the
     *                          default because 2 falls to an offline attack on a fast
     *                          hash, and 4 rejects passwords most people can remember.
     */
    /** Remembering nothing by default: refusing reuse costs a hash verification per entry. */
    public Keep $keep;

    public function __construct(
        public int $minimumScore = 3,
        public int $minimumLength = 12,
        ?Keep $keep = null,
        public ?DateInterval $maximumAge = null,
        public UnreadableHistory $unreadableHistory = UnreadableHistory::Refuse,
    ) {
        if ($minimumScore < Score::MINIMUM || $minimumScore > Score::MAXIMUM) {
            throw InvalidPasswordRecipe::scoreOutOfRange($minimumScore);
        }

        // Not a promoted default: Keep's constructor is private so the type cannot be
        // built in an initializer, and making it public to satisfy the signature would
        // reopen the unvalidated path the whole value object exists to close.
        $this->keep = $keep ?? Keep::none();
    }

    public function withMinimumScore(int $score): self
    {
        return new self($score, $this->minimumLength, $this->keep, $this->maximumAge, $this->unreadableHistory);
    }

    public function withMinimumLength(int $length): self
    {
        return new self($this->minimumScore, $length, $this->keep, $this->maximumAge, $this->unreadableHistory);
    }

    public function withKeep(Keep $keep): self
    {
        return new self($this->minimumScore, $this->minimumLength, $keep, $this->maximumAge, $this->unreadableHistory);
    }

    public function withMaximumAge(?DateInterval $maximumAge): self
    {
        return new self($this->minimumScore, $this->minimumLength, $this->keep, $maximumAge, $this->unreadableHistory);
    }

    /** Whether reuse of previous passwords is refused at all. */
    public function refusesReuse(): bool
    {
        return ! $this->keep->isNone();
    }

    /** Whether the current password ever has to be changed on age alone. */
    public function expires(): bool
    {
        return $this->maximumAge instanceof DateInterval;
    }
}
