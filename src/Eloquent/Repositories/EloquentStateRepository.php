<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Eloquent\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;
use Simtabi\Laranail\Password\Domain\Contracts\StateRepository;
use Simtabi\Laranail\Password\Domain\Contracts\TenantPurgeable;
use Simtabi\Laranail\Password\Eloquent\Concerns\ResolvesAccount;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Eloquent\Models\PasswordStateRecord;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordSnapshot;

/**
 * The per-account password state, over Eloquent.
 *
 * **Every write is an upsert against the unique index**, never a read followed by a
 * write. Two password changes landing in the same second are not hypothetical — a
 * double-submitted form produces them — and a check-then-insert has a window between the
 * check and the insert in which the other request inserts. On SQLite and PostgreSQL the
 * loser then fails on the constraint; on MySQL, where `ON DUPLICATE KEY UPDATE` ignores
 * the stated conflict columns, a mismatched index would instead produce two rows and no
 * error, leaving the account with two states and a reader that sees whichever the
 * database returns first.
 */
final readonly class EloquentStateRepository implements StateRepository, TenantPurgeable
{
    use ResolvesAccount;

    public function __construct(private TenantResolver $tenants) {}

    public function snapshot(Authenticatable $user): PasswordSnapshot
    {
        $record = $this->query($user)->first();

        // Never null. An account with no row has no facts, not an error, and returning
        // null here would push `?->` and a three-state reading ("true, false, or the
        // package is not installed") onto every caller — which is the shape this package
        // exists to retire.
        return $record instanceof PasswordStateRecord
            ? $record->toSnapshot()
            : PasswordSnapshot::empty();
    }

    public function passwordChanged(
        Authenticatable $user,
        PasswordOrigin $origin,
        ?CarbonImmutable $at = null,
    ): void {
        $at ??= CarbonImmutable::now();

        // Clearing the requirement is part of this write, not a second call. A change
        // that recorded the new password and left `change_required_at` standing would
        // send the account holder back to the change screen they just completed, and
        // every time after that.
        $this->upsert($user, [
            'set_at'                 => $at,
            'origin'                 => $origin->value,
            'change_required_at'     => null,
            'change_required_reason' => null,
        ]);
    }

    public function requireChange(Authenticatable $user, ?string $reason = null): void
    {
        $this->upsert($user, [
            'change_required_at'     => CarbonImmutable::now(),
            'change_required_reason' => $reason,
        ]);
    }

    public function clearChangeRequirement(Authenticatable $user): void
    {
        $this->upsert($user, [
            'change_required_at'     => null,
            'change_required_reason' => null,
        ]);
    }

    public function forget(Authenticatable $user): void
    {
        $this->query($user)->delete();
    }

    public function forgetTenant(string $tenantId): int
    {
        return PasswordStateRecord::query()->where('tenant_id', $tenantId)->toBase()->delete();
    }

    /**
     * One row per account, written without reading first.
     *
     * The conflict target is `('user_type', 'user_id')` and must match the unique index
     * the migration creates exactly — the migration's own comment explains why that
     * agreement is pinned by a test rather than left to the driver.
     *
     * `tenant_id` is in the inserted values and NOT in the updated ones: it is stamped
     * when the row is created and never rewritten, so a later request arriving in a
     * different tenant context cannot silently reassign an existing account's rows.
     *
     * @param array<string, mixed> $values
     */
    private function upsert(Authenticatable $user, array $values): void
    {
        $key = [
            'user_type' => $this->accountType($user),
            'user_id'   => $this->writableAccountId($user),
        ];

        $now = CarbonImmutable::now();

        PasswordStateRecord::query()->upsert(
            [[
                ...$key,
                ...$values,
                'tenant_id'  => $this->tenants->currentTenantId($user),
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['user_type', 'user_id'],
            [...array_keys($values), 'updated_at'],
        );
    }

    /** @return Builder<PasswordStateRecord> */
    private function query(Authenticatable $user): Builder
    {
        return PasswordStateRecord::query()
            ->where('user_type', $this->accountType($user))
            ->where('user_id', $this->accountId($user));
    }
}
