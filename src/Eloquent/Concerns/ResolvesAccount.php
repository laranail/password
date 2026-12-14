<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Eloquent\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;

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
     * The key, as a string, because the column is a string for every key type.
     *
     * A non-scalar identifier yields an empty string rather than a type error. That
     * cannot happen through any guard Laravel ships, and an empty key matches no row, so
     * the failure mode is "this account has no history" rather than "this account shares
     * another account's history" — the right direction to fail for a check whose answer
     * decides whether a password is accepted.
     */
    private function accountId(Authenticatable $user): string
    {
        $id = $user->getAuthIdentifier();

        return is_scalar($id) ? (string) $id : '';
    }
}
