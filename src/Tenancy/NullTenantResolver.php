<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Tenancy;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;

/**
 * The default: no tenant context, so nothing is stamped.
 *
 * A real null object rather than a nullable dependency — every caller gets a resolver
 * and none of them branches on whether tenancy is configured. Bound unless a consumer
 * binds its own.
 */
final readonly class NullTenantResolver implements TenantResolver
{
    public function currentTenantId(?Authenticatable $user = null): ?string
    {
        return null;
    }
}
