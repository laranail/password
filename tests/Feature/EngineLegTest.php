<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Simtabi\Laranail\Password\Tests\TestCase;

/*
|--------------------------------------------------------------------------
| The engine leg is the engine it claims to be
|--------------------------------------------------------------------------
|
| These two tables carry a string account key and a morph written out by hand, and SQLite
| accepts column shapes MySQL and PostgreSQL refuse -- the package this replaces could not
| store a row for a UUID-keyed account and, on SQLite, failed without saying so. So the
| MySQL and PostgreSQL legs are the ones that carry the guarantee.
|
| Which is why a leg that quietly fell back to SQLite would be the worst outcome available:
| it reports a green "MySQL run" having tested nothing MySQL does differently. The harness
| reads `DB_CONNECTION` in one place, and one typo, one unset variable or one `putenv` in a
| bootstrap is all it takes. These assert the connection the suite actually holds, rather
| than the one it was asked for.
|
*/

it('runs on the engine DB_CONNECTION names', function (): void {
    expect(DB::connection()->getDriverName())->toBe(TestCase::requestedDriver());
});

it('has built the package tables on that engine', function (): void {
    expect(Schema::hasTable('laranail_password_history'))->toBeTrue()
        ->and(Schema::hasTable('laranail_password_states'))->toBeTrue()
        ->and(Schema::connection(null)->getConnection()->getDriverName())
        ->toBe(TestCase::requestedDriver());
});
