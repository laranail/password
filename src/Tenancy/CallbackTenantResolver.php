<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Tenancy;

use Closure;
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;

/**
 * Reads the current tenant from a closure a consumer registers, for the common case
 * where the tenancy package already has an accessor and a whole class is overkill:
 *
 * ```php
 * Password::resolveTenantUsing(fn () => Tenant::current()?->getKey());
 * ```
 *
 * The closure is called per resolution, never memoised. A tenant is request-derived
 * state, and caching it on a container binding is how a queue worker stamps one
 * tenant's id onto the next tenant's rows.
 */
final readonly class CallbackTenantResolver implements TenantResolver
{
    public function __construct(private Closure $resolver) {}

    public function currentTenantId(): ?string
    {
        $id = ($this->resolver)();

        return is_scalar($id) ? (string) $id : null;
    }
}
