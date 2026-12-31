<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Facades;

use Illuminate\Support\Facades\Facade;
use Simtabi\Laranail\Password\PasswordManager;

/**
 * @method static \Simtabi\Laranail\Password\Builders\PasswordBuilder make()
 * @method static \Simtabi\Laranail\Password\Builders\PassphraseBuilder passphrase()
 * @method static \Simtabi\Laranail\Password\Domain\ValueObjects\Score score(string $password, array<int, string> $userInputs = [])
 * @method static \Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy policy()
 * @method static void usePolicy(\Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy $policy)
 * @method static bool usedBefore(\Illuminate\Contracts\Auth\Authenticatable $user, string $candidate, ?\Simtabi\Laranail\Password\Domain\ValueObjects\Keep $keep = null)
 * @method static \Simtabi\Laranail\Password\Domain\ValueObjects\PasswordSnapshot snapshot(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static void recordChange(\Illuminate\Contracts\Auth\Authenticatable $user, ?\Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword $outgoing, \Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin $origin = \Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin::Chosen, ?\Simtabi\Laranail\Password\Domain\ValueObjects\Keep $keep = null, ?\Carbon\CarbonImmutable $at = null)
 * @method static void requireChange(\Illuminate\Contracts\Auth\Authenticatable $user, ?string $reason = null)
 * @method static void clearChangeRequirement(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static bool changeRequired(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static void forget(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static void forgetHistory(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static list<\Carbon\CarbonImmutable> changedAt(\Illuminate\Contracts\Auth\Authenticatable $user, ?\Simtabi\Laranail\Password\Domain\ValueObjects\Keep $keep = null)
 * @method static int prune(\Illuminate\Contracts\Auth\Authenticatable $user, ?\Simtabi\Laranail\Password\Domain\ValueObjects\Keep $keep = null)
 *
 * @see PasswordManager
 *
 * **This class name collides with `Illuminate\Support\Facades\Password`**, the
 * framework's password-broker facade, and the collision is in PHP's own `use`
 * statements rather than in any registry — so it is a readability problem, not a
 * correctness one. A file needing both aliases one:
 *
 * ```php
 * use Illuminate\Support\Facades\Password as PasswordBroker;
 * use Simtabi\Laranail\Password\Facades\Password;
 * ```
 *
 * The package registers **no** class alias, deliberately. `aliases` is a flat global map
 * the application owns, and claiming `Password` in it would shadow the framework's broker
 * for every file in the application that does not import one explicitly.
 */
final class Password extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PasswordManager::class;
    }
}
