<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Providers;

use DateInterval;
use ZxcvbnPhp\Zxcvbn;
use InvalidArgumentException;
use Illuminate\Support\Facades\Route;
use Illuminate\Contracts\Events\Dispatcher;
use Simtabi\Laranail\Package\Tools\Package;
use Illuminate\Database\ConnectionInterface;
use Simtabi\Laranail\Password\PasswordManager;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Database\Events\MigrationStarted;
use Simtabi\Laranail\Password\Http\MeterController;
use Simtabi\Laranail\Password\Rules\StrongPassword;
use Simtabi\Laranail\Password\Rules\UnusedPassword;
use Simtabi\Laranail\Password\Scorers\ZxcvbnScorer;
use Illuminate\Database\ConnectionResolverInterface;
use Simtabi\Laranail\Password\Commands\CheckCommand;
use Simtabi\Laranail\Password\Commands\PruneCommand;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Simtabi\Laranail\Password\Commands\GenerateCommand;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Tenancy\NullTenantResolver;
use Simtabi\Laranail\Package\Tools\Database\MigrationGuard;
use Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy;
use Simtabi\Laranail\Password\Domain\Services\ReuseChecker;
use Simtabi\Laranail\Password\Domain\ValueObjects\WordList;
use Simtabi\Laranail\Password\Tenancy\ColumnTenantResolver;
use Simtabi\Laranail\Validation\Builder\Nodes\PasswordRule;
use Simtabi\Laranail\Password\Commands\RequireChangeCommand;
use Simtabi\Laranail\Package\Tools\Database\GuardedOperation;
use Simtabi\Laranail\Package\Tools\Listeners\GuardMigrations;
use Simtabi\Laranail\Password\Domain\Contracts\PasswordScorer;
use Simtabi\Laranail\Password\Domain\Contracts\TenantResolver;
use Simtabi\Laranail\Password\Domain\Policy\UnreadableHistory;
use Simtabi\Laranail\Password\Domain\Services\PasswordFactory;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Simtabi\Laranail\Password\Domain\Contracts\StateRepository;
use Simtabi\Laranail\Password\Domain\Services\PassphraseFactory;
use Simtabi\Laranail\Password\Domain\Contracts\HistoryRepository;
use Simtabi\Laranail\Password\Eloquent\Models\PasswordStateRecord;
use Simtabi\Laranail\Password\Eloquent\Models\PasswordHistoryEntry;
use Simtabi\Laranail\Package\Tools\Providers\PackageServiceProvider;
use Simtabi\Laranail\Password\Domain\Services\PasswordChangeRecorder;
use Simtabi\Laranail\Password\Eloquent\Repositories\EloquentStateRepository;
use Simtabi\Laranail\Password\Eloquent\Repositories\EloquentHistoryRepository;

/**
 * The one provider. Config, bindings, migrations, commands, routes and the optional
 * bridge into laranail/validation.
 *
 * This is the only class in the package permitted to read config or touch a facade —
 * everything else takes its collaborators in a constructor, which is what makes the rest
 * of the package testable without a booted framework and is asserted by the facade-call
 * guard in this package's own suite.
 */
class PasswordServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laranail/password')
            ->hasTranslations();
    }

    public function registeringPackage(): void
    {
        // The nesting in the PUBLISHED path is what produces the key read below. A file
        // published flat as config/laranail-password.php loads under `laranail-password`,
        // and every read here would silently fall back to its inline default. The publish
        // target and this key are pinned together by PublishedConfigPathTest.
        $this->mergeConfigFrom($this->configPath(), 'laranail.password');

        $this->registerScoring();
        $this->registerPersistence();
        $this->registerPolicy();

        // scoped, not singleton: the manager holds the policy and the repositories, and
        // the repositories stamp the current tenant onto rows they write. A singleton
        // would carry one request's tenant into the next one under Octane and on a queue
        // worker — the exact shape of leak that makes tenancy bugs unreproducible.
        $this->app->scoped(PasswordManager::class);
    }

    public function bootingPackage(): void
    {
        $this->configureModelTables();
        $this->loadMigrationsFrom($this->packagePath('database/migrations'));
        $this->registerMigrationGuard();
        $this->registerValidationBridge();
        $this->registerMeterRoute();

        if ($this->app->runningInConsole()) {
            $this->publishes(
                [$this->configPath() => config_path('laranail/password.php')],
                $this->package->getNamespacedPublishTag('config'),
            );

            $this->publishes(
                [$this->packagePath('database/migrations') => database_path('migrations')],
                $this->package->getNamespacedPublishTag('migrations'),
            );

            $this->commands([
                CheckCommand::class,
                GenerateCommand::class,
                PruneCommand::class,
                RequireChangeCommand::class,
            ]);
        }
    }

    /** The scorer, its engine and the word list — all process-lifetime, all built once. */
    private function registerScoring(): void
    {
        // The engine loads and ranks roughly 30,000 dictionary entries in its constructor.
        // Built once per process, where the scorer it replaces built one per call — so a
        // strength meter rebuilt the dictionaries on every keystroke.
        $this->app->singletonIf(Zxcvbn::class, static fn (): Zxcvbn => new Zxcvbn);

        // singletonIf: an application-bound scorer wins whatever the provider order.
        $this->app->singletonIf(PasswordScorer::class, function (): PasswordScorer {
            $configured = $this->config()->get('laranail.password.scorer');

            if (is_string($configured) && is_subclass_of($configured, PasswordScorer::class)) {
                $resolved = $this->app->make($configured);

                if ($resolved instanceof PasswordScorer) {
                    return $resolved;
                }
            }

            return new ZxcvbnScorer(
                $this->app->make(Zxcvbn::class),
                $this->siteWideInputs(),
            );
        });

        // 7,776 words, read from disk once per process. `word_list` points at a file of
        // the application's own -- a localised vocabulary, or a shorter one -- and null
        // means the bundled EFF list. Resolved here rather than in the factory so the read
        // happens once and an unreadable path fails at the first use, naming the path,
        // instead of once per generated passphrase.
        $this->app->singletonIf(WordList::class, function (): WordList {
            $path = $this->config()->get('laranail.password.word_list');

            return WordList::fromFile(
                is_string($path) && $path !== ''
                    ? $path
                    : $this->packagePath('resources/data/eff-large-wordlist.txt'),
            );
        });

        $this->app->singletonIf(PasswordFactory::class);
        $this->app->singletonIf(PassphraseFactory::class);
    }

    /** Repositories, the reuse check and the transactional recorder. */
    private function registerPersistence(): void
    {
        // The resolver is named in config and built by the container, so it may take
        // constructor dependencies. ColumnTenantResolver is the one that needs an argument
        // -- which column to read -- and it is given the configured name here, because a
        // class name in config carries no constructor arguments with it.
        $this->app->scopedIf(TenantResolver::class, function (): TenantResolver {
            $tenancy = $this->config()->get('laranail.password.tenancy');
            $tenancy = is_array($tenancy) ? $tenancy : [];
            $resolver = $tenancy['resolver'] ?? NullTenantResolver::class;
            $column = $tenancy['user_column'] ?? 'tenant_id';

            if ($resolver === ColumnTenantResolver::class) {
                return new ColumnTenantResolver(is_string($column) && $column !== '' ? $column : 'tenant_id');
            }

            /** @var TenantResolver $instance */
            $instance = $this->app->make(is_string($resolver) ? $resolver : NullTenantResolver::class);

            return $instance;
        });
        $this->app->scopedIf(HistoryRepository::class, EloquentHistoryRepository::class);
        $this->app->scopedIf(StateRepository::class, EloquentStateRepository::class);

        // The recorder's transaction must run on the connection the repositories write to,
        // so it is given the configured one rather than whatever happens to be default. A
        // null connection name means the application's default, which is what Eloquent uses
        // too. Contextual, because `ConnectionInterface` is already an alias of the default
        // connection, so a plain binding for it never took effect.
        $this->app->when(PasswordChangeRecorder::class)->needs(ConnectionInterface::class)->give(function (): ConnectionInterface {
            $name = $this->config()->get('laranail.password.connection');

            return $this->app->make(ConnectionResolverInterface::class)
                ->connection(is_string($name) ? $name : null);
        });

        $this->app->scopedIf(ReuseChecker::class);
        $this->app->scopedIf(PasswordChangeRecorder::class);

        // Bound so a FormRequest can write `app(StrongPassword::class)->against([...])`.
        // Both rules take their collaborators in the constructor rather than reaching for
        // the container inside, so neither can be constructed with `new` — which is the
        // trade this package makes for rules that are testable in isolation and have no
        // hidden dependency on a booted framework.
        $this->app->bind(StrongPassword::class, fn (): StrongPassword => new StrongPassword(
            $this->app->make(PasswordScorer::class),
            $this->app->make(Translator::class),
            $this->app->make(PasswordPolicy::class),
        ));

        $this->app->bind(UnusedPassword::class, fn (): UnusedPassword => new UnusedPassword(
            $this->app->make(ReuseChecker::class),
            $this->app->make(AuthFactory::class),
            $this->app->make(PasswordPolicy::class),
        ));
    }

    /** The policy, assembled from config once per request. */
    private function registerPolicy(): void
    {
        $this->app->scopedIf(PasswordPolicy::class, function (): PasswordPolicy {
            $config = $this->config();

            $days = $this->wholeNumber('maximum_age_days', 0);

            return new PasswordPolicy(
                minimumScore: $this->wholeNumber('minimum_score', 3),
                minimumLength: $this->wholeNumber('minimum_length', 12),
                keep: Keep::of($this->wholeNumber('keep', 0)),
                maximumAge: $days > 0 ? new DateInterval('P' . $days . 'D') : null,
                unreadableHistory: UnreadableHistory::fromConfig(
                    $config->get('laranail.password.on_store_error'),
                ),
            );
        });
    }

    /**
     * A numeric policy setting. Unset or empty means the default; anything else that is not
     * a whole number is refused, because reading it as 0 would switch the check off.
     */
    private function wholeNumber(string $key, int $default): int
    {
        $value = $this->config()->get('laranail.password.policy.' . $key);

        if ($value === null || $value === '') {
            return $default;
        }

        $number = filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);

        return is_bool($value) || $number === null
            ? throw new InvalidArgumentException("laranail.password.policy.{$key} must be a whole number.")
            : $number;
    }

    /**
     * Point the models at the configured tables.
     *
     * Set here rather than read with `config()` inside each model's `getTable()`: a model
     * is built by the framework from a database row and has no constructor to inject into,
     * so the alternative is a hidden dependency in a class that cannot declare it. The
     * value is process-lifetime because config is, which is the lifetime a static may
     * legitimately hold.
     */
    private function configureModelTables(): void
    {
        $config = $this->config();

        $history = $config->get('laranail.password.history.table');
        $state = $config->get('laranail.password.state.table');

        PasswordHistoryEntry::resolveTableUsing(
            is_string($history) ? $history : PasswordHistoryEntry::DEFAULT_TABLE,
        );

        PasswordStateRecord::resolveTableUsing(
            is_string($state) ? $state : PasswordStateRecord::DEFAULT_TABLE,
        );

        // The same key the recorder's transaction is opened on, read once here so the two
        // cannot disagree. They did: the transaction resolved the configured connection
        // while the models resolved the default, so every write landed outside it.
        $connection = $config->get('laranail.password.connection');

        PasswordHistoryEntry::resolveConnectionUsing(is_string($connection) ? $connection : null);
        PasswordStateRecord::resolveConnectionUsing(is_string($connection) ? $connection : null);
    }

    /**
     * Refuse a destructive migration step outside the environments that rebuild their
     * schema.
     *
     * The rules live in laranail/package-tools and are shared with authkit, so this
     * supplies only what names this package in a refusal. The listener claims every
     * migration under this package's own directory, so the migrations carry no guard call
     * of their own.
     */
    private function registerMigrationGuard(): void
    {
        $this->app->make(Dispatcher::class)->listen(MigrationStarted::class, [new GuardMigrations(
            migrationsPath: $this->packagePath('database/migrations'),
            guard: static fn (GuardedOperation $operation): MigrationGuard => MigrationGuard::fromConfig(
                owner: 'laranail/password',
                configKey: 'laranail.password.guard',
                operation: $operation,
                envPrefix: 'LARANAIL_PASSWORD',
            ),
            defaultConsequence: 'it drops password history and forced-change flags that cannot be rebuilt from the schema',
        ), 'handle']);
    }

    /**
     * The one-way, guarded bridge into laranail/validation: when it is installed, its
     * `password()` builder node gains `->strength()` and `->notReused()`.
     *
     * One way, because the validator knows nothing of this package — it only `suggest`s
     * it. Detected once, here, rather than probed per call.
     */
    private function registerValidationBridge(): void
    {
        if (! class_exists(PasswordRule::class)) {
            return;
        }

        $container = $this->app;

        PasswordRule::macro('strength', function (?int $minimumScore = null) use ($container): mixed {
            $rule = $container->make(StrongPassword::class);

            return $this->rule($minimumScore === null ? $rule : $rule->atLeast($minimumScore));
        });

        // $newAccount is the signup case, and it has to be expressible here. The rule
        // refuses rather than passes when it cannot find a subject -- a reuse check that
        // silently skipped would be the worse failure on a change-password form -- but a
        // registration form has no account to check against, and that is not a mistake.
        // The retired package no-opped for both, so a signup form was silently unchecked;
        // this keeps the loud default and names the exception.
        PasswordRule::macro('notReused', function (?int $keep = null, bool $newAccount = false) use ($container): mixed {
            $rule = $container->make(UnusedPassword::class);

            if ($keep !== null) {
                $rule = $rule->keeping($keep);
            }

            return $this->rule($newAccount ? $rule->forNewAccount() : $rule);
        });
    }

    /**
     * The opt-in strength meter — off by default, and throttled whatever the configured
     * middleware list says.
     *
     * The throttle is appended rather than merged, so a consumer cannot remove it by
     * overriding `middleware`. It is not a default to be tuned away: the endpoint runs a
     * CPU-bound scorer on an unauthenticated request body.
     */
    private function registerMeterRoute(): void
    {
        $meter = $this->config()->get('laranail.password.meter');

        if (! is_array($meter) || ($meter['enabled'] ?? false) !== true) {
            return;
        }

        $path = is_string($meter['path'] ?? null) ? $meter['path'] : 'laranail/password/meter';
        $throttle = is_string($meter['throttle'] ?? null) ? $meter['throttle'] : '20,1';

        $middleware = array_values(array_filter(
            is_array($meter['middleware'] ?? null) ? $meter['middleware'] : ['web'],
            is_string(...),
        ));

        Route::post($path, MeterController::class)
            ->middleware([...$middleware, 'throttle:' . $throttle])
            ->name('laranail-password.meter');
    }

    /** @return list<string> */
    private function siteWideInputs(): array
    {
        $inputs = $this->config()->get('laranail.password.user_inputs', []);

        return array_values(array_filter(is_array($inputs) ? $inputs : [], is_string(...)));
    }

    private function configPath(): string
    {
        return $this->packagePath('config/laranail-password.php');
    }

    /**
     * The host's config repository, typed.
     *
     * `$this->app['config']` is array access on a container and resolves to `mixed`, so
     * every read through it is unchecked — which is how a package in this family came to
     * read a key it had never registered, for months, with a green suite. Resolving the
     * contract instead means a wrong key is a type error at the call site rather than a
     * null at runtime.
     */
    private function config(): ConfigRepository
    {
        return $this->app->make(ConfigRepository::class);
    }
}
