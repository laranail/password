<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Contracts;

/**
 * The tenant a write belongs to, stamped onto rows as they are written.
 *
 * Deliberately write-time only. The tenant id is **metadata**, never part of the key a
 * read or an upsert matches on: an account belongs to one account-holder whichever
 * tenant context the request happens to carry, and keying on the tenant would let the
 * same person hold two independent password histories — which is the same thing as
 * holding none.
 */
interface TenantResolver
{
    /** The current tenant's id, or null outside any tenant context. */
    public function currentTenantId(): ?string;
}
