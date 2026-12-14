<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Tenancy;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;

/**
 * Reads the current tenant from a closure a consumer registers, for the common case
 * where the tenancy package already has an accessor and a whole class is overkill:
 *
 * ```php
 * // In a service provider's register():
 * $this->app->scoped(TenantResolver::class, fn () => new CallbackTenantResolver(
 *     fn (?Authenticatable $user) => Tenant::current()?->getKey(),
 * ));
 * ```
 *
 * The closure is called per resolution, never memoised. A tenant is request-derived
 * state, and caching it on a container binding is how a queue worker stamps one
 * tenant's id onto the next tenant's rows.
 */
final readonly class CallbackTenantResolver implements TenantResolver
{
    public function __construct(private Closure $resolver) {}

    public function currentTenantId(?Authenticatable $user = null): ?string
    {
        $id = ($this->resolver)($user);

        return is_scalar($id) ? (string) $id : null;
    }
}
