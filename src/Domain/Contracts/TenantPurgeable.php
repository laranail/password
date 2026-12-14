<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Contracts;

/**
 * A repository that can drop everything belonging to one tenant.
 *
 * Separate from the repositories themselves because it is genuinely optional: a store
 * with no tenant column cannot implement it, and a caller discovers the capability with
 * `instanceof` rather than calling a method that throws. Offboarding a tenant needs it;
 * nothing else does.
 */
interface TenantPurgeable
{
    /** Returns how many rows went. */
    public function forgetTenant(string $tenantId): int;
}
