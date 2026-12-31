<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| laranail/password
|--------------------------------------------------------------------------
|
| Published to config/laranail/password.php, which Laravel loads under the key
| `laranail.password` — the nesting is load-bearing, not decoration. A file published
| flat as config/laranail-password.php loads under the key `laranail-password`, and
| every read in this package would then resolve to its inline default while reporting
| nothing. That is not hypothetical: it is the defect this package's own
| PublishedConfigPathTest exists to pin, measured in the package it replaces, where
| `keep`, `on_store_error` and the migration guards had never once been overridable.
|
| Every value here must survive `var_export()` — `config:cache` throws
| LogicException: Your configuration files are not serializable on a closure.
|
*/

return [

    /*
    |----------------------------------------------------------------------
    | Policy
    |----------------------------------------------------------------------
    |
    | The one policy every part of this package reads: the validation rules, the
    | generators' defaults, and the expiry check.
    |
    | A value that is not a whole number is left as it is, and refused when the policy is
    | built. Casting it would read a typo as 0, which switches the check off.
    |
    */

    'policy' => [

        // zxcvbn 0-4. 3 is "safely unguessable" (10^8 guesses) and is the default
        // because 2 falls to an offline attack on a fast hash, while 4 rejects most
        // passwords a person can actually remember.
        'minimum_score' => filter_var(env('LARANAIL_PASSWORD_MINIMUM_SCORE', 3), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE) ?? env('LARANAIL_PASSWORD_MINIMUM_SCORE'),

        // NIST SP 800-63B sets 8 as the floor and recommends more; 12 is the default
        // here because the score floor above does the real work and a longer minimum
        // mostly pushes people towards patterns the scorer already refuses.
        'minimum_length' => filter_var(env('LARANAIL_PASSWORD_MINIMUM_LENGTH', 12), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE) ?? env('LARANAIL_PASSWORD_MINIMUM_LENGTH'),

        // How many previous passwords are remembered and refused. 0 — the default —
        // keeps no archive at all, because the check is NOT free: it costs one hash
        // verification per remembered entry, at the application's own cost factor, on a
        // form that need not be authenticated. Turn it on deliberately, and rate-limit
        // the routes that reach it. Capped at 100; see the Keep value object.
        'keep' => filter_var(env('LARANAIL_PASSWORD_KEEP', 0), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE) ?? env('LARANAIL_PASSWORD_KEEP'),

        // Force a change once the current password is this old. Null disables expiry,
        // which is the default and matches NIST SP 800-63B: routine rotation makes
        // people pick predictable variations, and is worth less than refusing a weak
        // password in the first place. Set it only where a compliance regime demands it.
        'maximum_age_days' => env('LARANAIL_PASSWORD_MAXIMUM_AGE_DAYS'),

    ],

    /*
    |----------------------------------------------------------------------
    | Site-wide scoring context
    |----------------------------------------------------------------------
    |
    | Values an attacker guesses first against this application in particular — its own
    | name, its domain, its product names. Scored against every password, so
    | "acmecorp2026" rates 0 on the Acme Corp site.
    |
    | Per-account values (an email, a name) are passed per call by the validation rule's
    | ->against() instead: they belong to the request, not to the container.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | What the reuse rule does when the archive cannot be read
    |--------------------------------------------------------------------------
    |
    | 'fail' (the default) FAILS CLOSED: the change is refused with a validation
    | message. A password change is a security operation, and letting a possibly
    | reused password through because a table was unreachable is the worse error.
    |
    | 'degrade' opts into availability: the exception is report()ed and the rule
    | passes. Choose it only where an unreachable archive must not block a reset.
    |
    | Either way the exception never reaches the user as a 500: that is neither
    | of the two answers, and it tells an attacker the check did not run.
    |
    */

    'on_store_error' => env('LARANAIL_PASSWORD_ON_STORE_ERROR', 'fail'),

    'user_inputs' => [],

    /*
    |----------------------------------------------------------------------
    | Storage
    |----------------------------------------------------------------------
    */

    'connection' => env('LARANAIL_PASSWORD_CONNECTION'),

    'history' => [
        'table' => 'laranail_password_history',
    ],

    'state' => [
        'table' => 'laranail_password_states',
    ],

    /*
    |----------------------------------------------------------------------
    | Tenancy
    |----------------------------------------------------------------------
    |
    | Which tenant a row belongs to. The default resolver answers null, so every row is
    | written with no tenant and a single-tenant application needs nothing here.
    |
    | ColumnTenantResolver reads the column named below off the account being written
    | about -- not off the current request -- so an administrator resetting somebody
    | else's password stamps that person's tenant rather than their own. Point `resolver`
    | at your own class for anything else; it is resolved from the container, so it may
    | take constructor dependencies.
    |
    */

    'tenancy' => [

        'resolver' => Simtabi\Laranail\Password\Tenancy\NullTenantResolver::class,

        // Read by ColumnTenantResolver only, and ignored by the default resolver.
        'user_column' => 'tenant_id',

    ],

    /*
    |----------------------------------------------------------------------
    | Passphrase vocabulary
    |----------------------------------------------------------------------
    |
    | The words passphrases are drawn from. Null uses the bundled EFF large wordlist
    | (7,776 words, about 12.9 bits each); its
    | attribution ships beside it as resources/data/eff-large-wordlist.LICENSE.
    |
    | Point this at a newline-delimited file to use your own -- a localised list, or a
    | shorter one for a product with a reading-age constraint. The loader refuses a list
    | under 1,024 distinct words rather than quietly producing weaker passphrases, and
    | every entropy figure the package reports is computed from the list actually loaded.
    |
    */

    'word_list' => env('LARANAIL_PASSWORD_WORD_LIST'),

    /*
    |----------------------------------------------------------------------
    | Migration guards
    |----------------------------------------------------------------------
    |
    | Refuse a rollback that would drop a table holding password history or forced-change
    | flags. Rolling back is how a developer un-does the last migration; it is not how
    | anybody intends to erase an account's credential history, and the archive is not
    | something a re-run restores.
    |
    */

    'guard' => [

        'rollback' => [

            // Guarded by default: dropping these tables loses credential history that no
            // re-run rebuilds.
            'guarded' => true,

            // The escape hatch, read through config rather than env() directly, because
            // `config:cache` is routine on exactly the servers where this guard matters
            // and a bare env() read returns null once the configuration is cached — which
            // would shut the hatch for the one operator who needs it, at the worst moment.
            'allowed' => (bool) env('LARANAIL_PASSWORD_ROLLBACK_ALLOWED', false),

            // Omitted, so MigrationGuard::DEFAULT_ENVIRONMENTS applies: local machines,
            // CI and throwaway environments. `staging`, `uat` and `qa` are deliberately
            // NOT among them — shared environments hold real data — and an application
            // that wants one names it here.
            // 'environments' => ['local', 'testing'],

        ],

        'migrate' => [
            'guarded' => (bool) env('LARANAIL_PASSWORD_MIGRATE_GUARDED', false),
            'allowed' => (bool) env('LARANAIL_PASSWORD_MIGRATE_ALLOWED', false),

            // Omitted for the same reason as the rollback list above, and overridden the
            // same way.
            // 'environments' => ['local', 'testing'],
        ],

    ],

    /*
    |----------------------------------------------------------------------
    | Strength meter endpoint
    |----------------------------------------------------------------------
    |
    | An optional JSON endpoint for a live strength meter, OFF by default.
    |
    | It takes a password in a request body and runs a CPU-bound scorer over it, so it is
    | both an unauthenticated compute endpoint and a place passwords are sent over the
    | wire to be scored rather than used. The throttle below is part of the feature, not
    | a suggestion; the route is registered with it whatever else the middleware list
    | says.
    |
    */

    'meter' => [
        'enabled'    => (bool) env('LARANAIL_PASSWORD_METER_ENABLED', false),
        'path'       => env('LARANAIL_PASSWORD_METER_PATH', 'laranail/password/meter'),
        'middleware' => ['web'],
        'throttle'   => env('LARANAIL_PASSWORD_METER_THROTTLE', '20,1'),
    ],

];
