<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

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
    /**
     * The tenant to stamp on a write for $user, or null outside any tenant context.
     *
     * $user is the account the row belongs to, not whoever is making the request, and the
     * difference is the whole reason it is a parameter. An administrator resetting someone
     * else's password is a write about that person's account, so a resolver reading ambient
     * request context would stamp the administrator's tenant onto the subject's row. A
     * resolver that reads the subject's own record cannot make that mistake.
     *
     * It is optional because a purely ambient resolver ignores it, and because a read with
     * no subject in hand (a tenant-wide purge) still needs an answer.
     */
    public function currentTenantId(?Authenticatable $user = null): ?string;
}
