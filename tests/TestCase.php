<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Tests;

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Contracts\Config\Repository;
use Simtabi\Laranail\Password\Scorers\NullScorer;
use Simtabi\Laranail\Package\Tools\Testing\IsolatedTestCase;
use Simtabi\Laranail\Password\Domain\Contracts\PasswordScorer;
use Simtabi\Laranail\Package\Tools\Testing\AssertsNoFacadeCalls;
use Simtabi\Laranail\Password\Providers\PasswordServiceProvider;
use Simtabi\Laranail\Package\Tools\Testing\AssertsDocsConformance;
use Simtabi\Laranail\Package\Tools\Testing\AssertsRegisteredNames;
use Simtabi\Laranail\Package\Tools\Testing\AssertsNoLiteralCredentials;

abstract class TestCase extends IsolatedTestCase
{
    use AssertsDocsConformance;
    use AssertsNoFacadeCalls;
    use AssertsNoLiteralCredentials;
    use AssertsRegisteredNames;

    /**
     * The connection the suite runs on: SQLite in memory by default, a real engine when
     * `DB_CONNECTION` names one.
     *
     * Phase 4 of the merge plan asks for the migrations up and down on SQLite, MySQL and
     * PostgreSQL, and the harness had no seam for it: the driver was written into
     * `defineEnvironment`, so the two engine legs could not run at all. SQLite stays the
     * default, so a run with no variables set behaves exactly as before.
     *
     * The engine matters here rather than being a formality. These tables carry a string
     * account key and a morph written out by hand, and SQLite accepts column shapes the other
     * two refuse -- the package this replaces could not store a row for a UUID-keyed account
     * and failed silently on SQLite while doing it.
     *
     * @param string|null $database a different database on the same engine, for the
     *                              connection tests; null uses the suite's own.
     *
     * @return array<string, mixed>
     */
    public static function databaseConnectionConfig(?string $database = null): array
    {
        $driver = getenv('DB_CONNECTION') ?: 'sqlite';

        if ($driver === 'sqlite') {
            return [
                'driver' => 'sqlite',
                // A file rather than :memory: for a second connection -- two in-memory
                // handles are two different databases, which is the thing the connection
                // tests exist to tell apart.
                'database' => $database === null
                    ? ':memory:'
                    : (tempnam(sys_get_temp_dir(), 'laranail-password-') ?: ''),
                'prefix'                  => '',
                'foreign_key_constraints' => true,
            ];
        }

        $name = getenv('DB_DATABASE') ?: 'laranail_password';

        return [
            'driver'   => $driver,
            'host'     => getenv('DB_HOST') ?: '127.0.0.1',
            'port'     => getenv('DB_PORT') ?: ($driver === 'pgsql' ? '5432' : '3306'),
            'database' => $database === null ? $name : $name . '_' . $database,
            'username' => getenv('DB_USERNAME') ?: 'root',
            'password' => getenv('DB_PASSWORD') ?: '',
            'prefix'   => '',
            'charset'  => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
        ];
    }

    /** The driver the suite was asked to run on, so a leg can assert it got it. */
    public static function requestedDriver(): string
    {
        return getenv('DB_CONNECTION') ?: 'sqlite';
    }

    /** @return list<class-string> */
    protected function getPackageProviders($app): array
    {
        return [PasswordServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        /** @var Repository $config */
        $config = $app['config'];

        // Generated, never a literal. A session-backed route needs a real key, and the
        // familiar `base64:AAAA...=` placeholder is indistinguishable from a leaked key to
        // every secret scanner that reads it — sange refuses a push carrying one.
        $config->set('app.key', 'base64:' . base64_encode(random_bytes(32)));

        $config->set('database.default', 'testing');
        $config->set('database.connections.testing', static::databaseConnectionConfig());

        // The app's own user model, which the commands read from the framework's auth
        // config rather than from a key of ours.
        $config->set('auth.providers.users.model', Fixtures\User::class);

        // A real cost-1 bcrypt, so hash verification is fast enough to run hundreds of
        // times across the suite. Still a real hasher — substituting a fake one would make
        // the reuse tests agree with themselves rather than with Laravel.
        $config->set('hashing.driver', 'bcrypt');
        $config->set('hashing.bcrypt.rounds', 4);
    }

    protected function defineDatabaseMigrations(): void
    {
        // A real engine keeps its tables between tests; `:memory:` SQLite does not, and the
        // suite was written against that. Without this the second test reaches a `users`
        // table that already carries `tenant_id` and dies on a duplicate column -- which is
        // exactly what the first PostgreSQL run did, 123 of 124 cases, while reporting
        // nothing about the engine being the cause.
        if (static::requestedDriver() !== 'sqlite') {
            Schema::dropAllTables();
        }

        $this->loadLaravelMigrations();

        // A tenanted application carries its own tenant column; the framework's users
        // table has none. ColumnTenantResolver reads whatever column it is told to, so
        // the suite has to supply one to exercise it at all.
        Schema::table('users', function (Blueprint $table): void {
            $table->string('tenant_id', 64)->nullable();
        });

        // A UUID-keyed accounts table beside the framework's integer-keyed one, so the
        // suite can exercise both key types against the same package code. The package
        // this replaces could not store a row for a UUID-keyed account at all, and on
        // SQLite it failed without an error.
        Schema::create('uuid_users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        $this->artisan('migrate')->run();
    }

    /**
     * Swap in a scorer that rates everything at the top.
     *
     * For the tests whose subject is not strength. Called explicitly, never by default:
     * a harness that silently disabled scoring would make every strength assertion in the
     * suite pass by construction.
     */
    protected function withoutScoring(int $score = 4): void
    {
        $this->app->instance(PasswordScorer::class, new NullScorer($score));
        $this->app->forgetInstance(\Simtabi\Laranail\Password\Domain\Services\PasswordFactory::class);
    }
}
