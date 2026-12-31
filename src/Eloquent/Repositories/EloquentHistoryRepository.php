<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Eloquent\Repositories;

use DateTimeInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;
use Simtabi\Laranail\Password\Domain\Contracts\TenantPurgeable;
use Simtabi\Laranail\Password\Eloquent\Concerns\ResolvesAccount;
use Simtabi\Laranail\Password\Domain\Contracts\HistoryRepository;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Eloquent\Models\PasswordHistoryEntry;

/** The archive, over Eloquent. */
final readonly class EloquentHistoryRepository implements HistoryRepository, TenantPurgeable
{
    use ResolvesAccount;

    public function __construct(private TenantResolver $tenants) {}

    public function record(
        Authenticatable $user,
        HashedPassword $hash,
        Keep $keep,
        ?PasswordOrigin $origin = null,
    ): void {
        if ($keep->isNone()) {
            return;
        }

        // firstOrCreate, not create: a save that fires the underlying model event twice —
        // which a double-submitted form, a retried job or an observer chain all produce —
        // must not consume two of the remembered slots. Two rows for one hash silently
        // shortens the window the reuse check covers, by exactly the number of duplicates,
        // and nothing reports it.
        PasswordHistoryEntry::query()->firstOrCreate(
            [
                'user_type' => $this->accountType($user),
                'user_id'   => $this->writableAccountId($user),
                'password'  => $hash->value,
            ],
            [
                'origin'    => $origin,
                'set_at'    => null,
                'tenant_id' => $this->tenants->currentTenantId($user),
            ],
        );

        $this->prune($user, $keep);
    }

    /** @return list<HashedPassword> */
    public function recent(Authenticatable $user, Keep $keep): array
    {
        if ($keep->isNone()) {
            return [];
        }

        $hashes = [];

        foreach ($this->newest($user)->limit($keep->value)->pluck('password') as $hash) {
            $wrapped = HashedPassword::ofNullable($hash);

            if ($wrapped instanceof HashedPassword) {
                $hashes[] = $wrapped;
            }
        }

        return $hashes;
    }

    /** @return list<CarbonImmutable> */
    public function changedAt(Authenticatable $user, Keep $keep): array
    {
        if ($keep->isNone()) {
            return [];
        }

        $times = [];

        // `created_at`, not `set_at`: a row is written at the moment its password stops
        // being current, so created_at IS the moment of the change. set_at records when
        // that password came into force, which is the previous change — reading it here
        // would report every date one change too early, and plausibly, which is worse.
        foreach ($this->newest($user)->limit($keep->value)->pluck('created_at') as $at) {
            if ($at instanceof DateTimeInterface) {
                $times[] = CarbonImmutable::instance($at);
            }
        }

        return $times;
    }

    public function prune(Authenticatable $user, Keep $keep): int
    {
        // Keeping nothing means deleting everything, and it says so here rather than
        // arriving as an empty keep-set three lines down. This is the HALF of the defect
        // the Keep value object does not cover: Keep refuses a negative, and this refuses
        // to turn "no rows matched" into "delete every row". `prune --keep=-1` used to
        // reach a `limit(max(0, -1))`, pluck no ids, and delete the entire archive for
        // every account — with no confirmation and nothing a rollback restores.
        // ->toBase()->delete(), not ->delete(): Eloquent's own delete() forwards to exactly
        // this for a model with no soft deletes, and only the base builder's return value is
        // typed as the row count these methods promise. Neither model has delete events, so
        // nothing is skipped by going straight to it.
        if ($keep->isNone()) {
            return $this->query($user)->toBase()->delete();
        }

        $keepIds = $this->newest($user)->limit($keep->value)->pluck('id')->all();

        if ($keepIds === []) {
            return 0;
        }

        return $this->query($user)->whereNotIn('id', $keepIds)->toBase()->delete();
    }

    public function forget(Authenticatable $user): void
    {
        $this->query($user)->delete();
    }

    public function forgetTenant(string $tenantId): int
    {
        return PasswordHistoryEntry::query()->where('tenant_id', $tenantId)->toBase()->delete();
    }

    /**
     * Newest first, breaking ties on the primary key.
     *
     * `created_at` alone is not a total order: several entries can share a timestamp to
     * the second, and without the tie-break the keep-set a prune computes and the set a
     * read returns can disagree — so a prune deletes a row the reuse check was still
     * counting on.
     */
    /** @return Builder<PasswordHistoryEntry> */
    private function newest(Authenticatable $user): Builder
    {
        return $this->query($user)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** @return Builder<PasswordHistoryEntry> */
    private function query(Authenticatable $user): Builder
    {
        return PasswordHistoryEntry::query()
            ->where('user_type', $this->accountType($user))
            ->where('user_id', $this->accountId($user));
    }
}
