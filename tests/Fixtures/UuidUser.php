<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Tests\Fixtures;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Simtabi\Laranail\Password\Eloquent\Concerns\HasPassword;

/**
 * A UUID-keyed account.
 *
 * It exists for one reason: the packages this one replaces could not store history for
 * an account like this at all, and on SQLite they failed **silently** — `morphs('user')`
 * emits an integer column, SQLite's types are advisory, and the UUID went in truncated.
 * So every test of that package passed while the feature was broken for every consumer
 * that does not use integer keys. The fixture is how this package's suite can tell.
 */
final class UuidUser extends Authenticatable
{
    use HasPassword;
    use HasUuids;

    protected $table = 'uuid_users';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';
}
