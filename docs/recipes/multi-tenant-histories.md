# Keep histories apart per tenant

Stamp each archived hash with the tenant it belongs to, and purge a tenant without touching the rest.

Both tables carry an indexed, nullable `tenant_id`. It is nullable because most applications have
no tenants, and a column that must be filled would make the package harder to install than it is
to use.

## Resolve the tenant

```php
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;
use Simtabi\Laranail\Password\Tenancy\CallbackTenantResolver;

$this->app->scoped(
    TenantResolver::class,
    fn (): TenantResolver => new CallbackTenantResolver(
        static fn (): ?string => Tenant::current()?->getKey(),
    ),
);
```

`scoped`, not `singleton`. A tenant is request-derived, and a singleton holding one survives the
request under Octane and in a queue worker — so the next request on that worker writes rows
stamped with the previous request's tenant. That is the kind of leak nothing reports.

The closure is called on every resolution rather than memoised, so a job that switches tenant
mid-run is read correctly.

The default binding is `NullTenantResolver`, which answers `null`.

## What it affects

`tenant_id` is stamped on every row the repositories write, and indexed so a per-tenant sweep
does not scan the table.

It is **not** part of the reuse check. An account is one account, and its password history is
its own: scoping reuse by tenant would let the same person reuse a password by switching tenant,
which is not what "has this account used this password before" means.

It is **not** in the state table's unique index either — the index is `(user_type, user_id)`. A
nullable column in a unique index behaves differently per driver, and an account is one account
whether or not it has a tenant. `tenant_id` is written on insert and never in the update column
list, so re-recording a change does not move an account between tenants.

## Purging a tenant

```php
use Simtabi\Laranail\Password\Domain\Contracts\HistoryRepository;
use Simtabi\Laranail\Password\Domain\Contracts\StateRepository;

app(HistoryRepository::class)->forgetTenant($tenantId);
app(StateRepository::class)->forgetTenant($tenantId);
```

Both return the number of rows removed. Call them inside your own transaction if they must
commit with the rest of the tenant's deletion — they are deliberately separate so a tenant
teardown can order its own writes.

## Separate databases instead

If each tenant already has its own database, `tenant_id` is redundant — point the package at the
tenant connection instead:

```php
'connection' => null,   // the application's default, which your tenancy package switches
```

Most tenancy packages switch the default connection per request, so leaving this `null` is
usually all that is needed. The repositories resolve the connection per request for exactly that
reason.


## The resolver is asked about the subject, not the request

`currentTenantId()` takes the account being written about:

```php
public function currentTenantId(?Authenticatable $user = null): ?string;
```

That parameter exists because of administrative resets. A resolver reading ambient request
context answers with whoever is signed in — so an administrator resetting someone else's password
stamps **their own** tenant onto the subject's row, and a later tenant purge misses it. A resolver
that reads the subject's own record cannot make that mistake.

It is optional, so a purely ambient resolver can ignore it, and so a tenant-wide purge with no
subject in hand still gets an answer.

### Reading the tenant off the account's own column

```php
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;
use Simtabi\Laranail\Password\Tenancy\ColumnTenantResolver;

// In a service provider's register():
$this->app->scoped(TenantResolver::class, fn () => new ColumnTenantResolver('tenant_id'));
```

An account that is not an Eloquent model, or a column that does not exist, resolves to `null` —
"no tenant", which is what an untenanted install stamps. So this degrades to single-tenant
behaviour rather than throwing on a custom user provider.

### Anything else

```php
use Simtabi\Laranail\Password\Tenancy\CallbackTenantResolver;

$this->app->scoped(TenantResolver::class, fn () => new CallbackTenantResolver(
    fn (?Authenticatable $user) => Tenant::current()?->getKey(),
));
```

The closure runs per resolution and is never memoised: a tenant is request-derived state, and
caching it on a container binding is how a queue worker stamps one tenant's id onto the next
tenant's rows.

> **Bind the resolver in `register()`, before anything resolves a repository.** The repositories
> are `scoped` and take the resolver in their constructors, so rebinding it after one has been
> built leaves that instance alone and the new resolver is never asked.

---

[← Docs index](../../README.md#documentation)
