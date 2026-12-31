# laranail/password

Password strength, generation and reuse history for Laravel, as one package: the rule that
refuses a weak password and the generator that produces an acceptable one read the same policy.

No badges yet. `laranail/password` is not on GitHub or Packagist, so a version badge would
render as a broken "invalid" pill and a CI badge would point at no workflow runs. They go in
with the first release, not before — a badge is a claim, and four of them is not the goal.

## Install

```bash
composer require laranail/password
```

Requires PHP `^8.4.1 || ^8.5` and Laravel `^13.46`. laranail packages resolve through git VCS
repositories rather than Packagist — [installation](docs/installation.md) has the
`repositories` block your application needs.

## Quick start guide and usage

### Getting started

Publish the config and run the migrations:

```bash
php artisan vendor:publish --tag=laranail::password-config
php artisan vendor:publish --tag=laranail::password-migrations
php artisan migrate
```

The config lands at `config/laranail/password.php` and is read as `laranail.password.*`.
Nothing else is required: the strength rule works with no migrations at all, and the two
tables are needed only once you record password changes. The strength-meter endpoint is off
until you switch it on.

To record password changes and answer reuse questions per account, add the trait to the model
your application authenticates:

```php
use Illuminate\Foundation\Auth\User as Authenticatable;
use Simtabi\Laranail\Password\Eloquent\Concerns\HasPassword;

class User extends Authenticatable
{
    use HasPassword;
}
```

### Usage

Validate a password against the policy:

```php
use Simtabi\Laranail\Password\Rules\StrongPassword;
use Simtabi\Laranail\Password\Rules\UnusedPassword;

$request->validate([
    'password' => [
        'required',
        'confirmed',
        app(StrongPassword::class)->against(['name', 'email']),
        app(UnusedPassword::class)->for($request->user()),
    ],
]);
```

Generate one the same policy accepts:

```php
use Simtabi\Laranail\Password\Facades\Password;

Password::make()->generate();                                   // 16 chars, four classes, score >= 3
Password::make()->length(24)->dropAmbiguous()->generate();      // no 0/O/1/l/I, for reading aloud
Password::passphrase()->words(6)->separator('-')->generate();   // 77.5 bits from the EFF large list
```

Record a change, so the reuse rule has something to check:

```php
Password::recordChange($user, $outgoingHash, PasswordOrigin::Chosen);
```

More in [getting started](docs/getting-started.md), and the whole index below.

## <a name="documentation"></a>Documentation

### Guides

- [Installation](docs/installation.md) — requirements, VCS repositories, publishing, supported drivers
- [Getting started](docs/getting-started.md) — the first policy, rule and generated password
- [Configuration](docs/configuration.md) — every key, what reads it, and what happens when it is wrong
- [Architecture](docs/architecture.md) — the layers, why the two packages merged, and what was deliberately left out
- [Upgrading](docs/upgrading.md) — moving off `laranail/password-tools` and `laranail/password-history`
- [Credits](docs/credits.md) — the third-party work this package builds on

### Reference

- [Generating passwords](docs/tools/generating-passwords.md) — the builders, the character classes, the guarantees
- [Passphrases](docs/tools/passphrases.md) — the EFF list, entropy, and what the figure excludes
- [Scoring](docs/tools/scoring.md) — the zxcvbn engine, its feedback keys, and what it cannot see
- [Validation rules](docs/tools/validation-rules.md) — `StrongPassword`, `UnusedPassword`, and the bridge into `laranail/validation`
- [History and reuse](docs/tools/history-and-reuse.md) — the archive, `keep`, and how reuse is decided
- [Password state](docs/tools/password-state.md) — snapshots, forced changes, and expiry
- [Commands](docs/tools/commands.md) — the four Artisan commands and their guards
- [Strength meter](docs/tools/strength-meter.md) — the opt-in endpoint and its throttle

### Recipes

- [Enforce a password policy](docs/recipes/enforce-a-password-policy.md)
- [Record a password change](docs/recipes/record-a-password-change.md)
- [Require a password change](docs/recipes/require-a-password-change.md)
- [Use your own storage](docs/recipes/use-your-own-storage.md) — implement the two repository contracts
- [Prune the archive](docs/recipes/prune-the-archive.md)
- [Keep histories apart per tenant](docs/recipes/multi-tenant-histories.md)
- [Swap the scoring engine](docs/recipes/swap-the-scoring-engine.md)

### Project

- [Release](docs/release.md) — how a version is cut and what the tag means
- [Changelog](CHANGELOG.md)
- [Contributing](CONTRIBUTING.md)
- [Security policy](SECURITY.md)

## Contributing & security

Contributions are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md) for the conventions, the
gates, and how to run them.

Report a vulnerability through GitHub's private vulnerability reporting, or to
`security@simtabi.com`. Please do not open a public issue for one. The full policy is in
[SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
