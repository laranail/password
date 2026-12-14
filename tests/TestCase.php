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
        $config->set('database.connections.testing', [
            'driver'                  => 'sqlite',
            'database'                => ':memory:',
            'prefix'                  => '',
            'foreign_key_constraints' => true,
        ]);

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
