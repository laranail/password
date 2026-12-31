<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Eloquent\Concerns;

use Stringable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\Exceptions\UnidentifiedAccount;

/**
 * Turns an authenticatable into the `(user_type, user_id)` pair both tables key on.
 *
 * Shared because the two repositories must agree exactly: if one wrote the class name
 * and the other the morph alias, an account would have two archives and a state row
 * neither of them could find — and every test that exercises one repository at a time
 * would pass.
 */
trait ResolvesAccount
{
    /**
     * The morph alias, so renaming the user class does not orphan an account's rows.
     *
     * `getMorphClass()` reads the application's own morph map when it has one and falls
     * back to the class name, which is what Eloquent itself writes elsewhere. An
     * authenticatable that is not an Eloquent model — a custom guard's user object — has
     * no morph map to consult, so its class name is the only answer available.
     */
    private function accountType(Authenticatable $user): string
    {
        return $user instanceof Model ? $user->getMorphClass() : $user::class;
    }

    /**
     * The key, as a string, because the column is a string for every key type. A value object
     * such as a UUID class is read through `__toString()`.
     *
     * Anything else yields an empty string, which matches no row: reads answer "no history"
     * rather than another account's history. Writes use {@see writableAccountId()}.
     */
    private function accountId(Authenticatable $user): string
    {
        $id = $user->getAuthIdentifier();

        return is_scalar($id) || $id instanceof Stringable ? (string) $id : '';
    }

    /**
     * @throws UnidentifiedAccount when the key is empty, which every such account would share.
     */
    private function writableAccountId(Authenticatable $user): string
    {
        $id = $this->accountId($user);

        return $id !== '' ? $id : throw UnidentifiedAccount::missingIdentifier();
    }
}
