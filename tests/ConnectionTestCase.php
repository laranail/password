<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Tests;

use Illuminate\Support\Facades\Schema;
use Illuminate\Contracts\Config\Repository;

/**
 * The harness for the `connection` tests: the package's tables on a named connection.
 *
 * Its own directory and its own case, which is the arrangement tests/Pest.php describes: a
 * suite needing different boot-time config cannot use a beforeEach, because that runs after
 * the application is already up and cannot affect what a provider registered while booting.
 *
 * The setting is applied in defineEnvironment because the provider reads it once in bootingPackage(), which is the
 * ordering a real application has — config files load, then providers boot. A test that set
 * it from its own body would be asserting against a static already resolved, and would fail
 * against correct code.
 */
abstract class ConnectionTestCase extends TestCase
{
    /**
     * The second database keeps its rows between tests on a real engine, and the parent only
     * clears the default connection.
     *
     * Found by running this leg: the archive count read 5 where the case asserts 1, because
     * four earlier tests had written to the same PostgreSQL database and nothing cleared it.
     * On `:memory:` SQLite both databases vanish with the process, so the suite never needed
     * this and the gap only shows on the engines the tables actually ship against.
     */
    protected function defineDatabaseMigrations(): void
    {
        if (static::requestedDriver() !== 'sqlite') {
            Schema::connection('password_store')->dropAllTables();
        }

        parent::defineDatabaseMigrations();
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        /** @var Repository $config */
        $config = $app['config'];

        // A second database on the same engine. On SQLite that is a file rather than
        // :memory:, because two in-memory handles are two different databases, which is
        // the only way to tell "wrote to the other connection" apart from "wrote nowhere".
        $config->set('database.connections.password_store', static::databaseConnectionConfig('store'));

        $config->set('laranail.password.connection', 'password_store');
    }
}
