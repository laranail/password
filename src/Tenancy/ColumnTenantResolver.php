<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;

/**
 * Single-database tenancy: read the tenant off the account's own column, `tenant_id` by default.
 *
 * This reads the **subject's** column, never ambient request context, so an administrator
 * resetting someone else's password stamps that person's tenant rather than their own. That
 * is the difference the contract's `$user` parameter exists for, and it is why this ships as
 * a class instead of being left to a closure over `auth()`.
 *
 * No dependency on any tenancy package. Tenant-per-database and ambient-context tenancy use
 * {@see CallbackTenantResolver} instead, rather than a shipped adapter per package: an adapter
 * means depending on that package's API and tracking it.
 */
final readonly class ColumnTenantResolver implements TenantResolver
{
    public function __construct(private string $column = 'tenant_id') {}

    public function currentTenantId(?Authenticatable $user = null): ?string
    {
        // Not an Eloquent model, or no subject: there is no column to read. Null is "no
        // tenant", which is what an untenanted install stamps, so this degrades to the
        // single-tenant behaviour rather than throwing on a custom user provider.
        if (! $user instanceof Model) {
            return null;
        }

        $id = $user->getAttribute($this->column);

        return is_scalar($id) && (string) $id !== '' ? (string) $id : null;
    }
}
