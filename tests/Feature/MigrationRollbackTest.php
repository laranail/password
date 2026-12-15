<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| The migrations come back down
|--------------------------------------------------------------------------
|
| Both migrations ship a `down()`, and until now nothing ran one. The suite migrates in
| every test, so "up" was covered a hundred times over and "down" not once -- and the two
| are not symmetrical here. These tables reference the accounts table through a morph
| written out by hand, and a foreign key dropped in the wrong order is an error on MySQL
| and PostgreSQL that SQLite will simply accept.
|
| A `down()` nobody runs is a `down()` nobody knows works, and it is reached on the one day
| it matters: a release rolled back in production.
|
*/

/*
 * There is deliberately no second case re-migrating after the rollback. One was written and
 * removed in the same change: `up()` creates each table only when absent -- "running this
 * twice, or against a database that already holds the table, is safe" -- so `migrate` after a
 * `down()` that dropped nothing still exits 0, and the case passed with the very defect it
 * was written to catch. Proven, not assumed: with `down()` neutered it stayed green on all
 * three engines while the case below went red on all three.
 */

it('drops both tables on rollback, on whichever engine the leg runs', function (): void {
    expect(Schema::hasTable('laranail_password_history'))->toBeTrue()
        ->and(Schema::hasTable('laranail_password_states'))->toBeTrue();

    $this->artisan('migrate:rollback')->run();

    expect(Schema::hasTable('laranail_password_history'))->toBeFalse()
        ->and(Schema::hasTable('laranail_password_states'))->toBeFalse();
});
