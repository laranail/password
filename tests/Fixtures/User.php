<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Simtabi\Laranail\Password\Eloquent\Concerns\HasPassword;

/** An ordinary integer-keyed account, on Laravel's own `users` table. */
final class User extends Authenticatable
{
    use HasPassword;

    protected $table = 'users';

    protected $guarded = [];

    public $timestamps = true;
}
