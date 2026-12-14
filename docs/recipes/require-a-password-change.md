# Require a password change

Flag an account, say why, and let the change itself clear the flag.

## Flag it

```php
use Simtabi\Laranail\Password\Facades\Password;

Password::requireChange($user, 'compromised in the 2026-12 incident');
```

Or for everyone affected:

```bash
php artisan laranail::password.require-change --reason="2026-12 incident"
```

Without `--user` that command affects every account, so it confirms first — in every
environment, not only production — and `--force` skips the prompt for a scripted run.

## Read it

```php
$user->passwordChangeRequired();                      // the flag only
Password::changeRequired($user);                      // the flag, or past the policy's maximum age
Password::snapshot($user)->changeRequiredReason;      // why
```

The reason is stored rather than only announced, so the screen can say why and an audit can say
who was asked and when.

## Act on it

```php
final class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && Password::changeRequired($user) && ! $request->routeIs('password.*')) {
            return redirect()->route('password.edit');
        }

        return $next($request);
    }
}
```

Exclude the password routes themselves, or the redirect loops.

## It clears itself

```php
$user->recordPasswordChange($outgoing, PasswordOrigin::Chosen);
```

That clears the requirement as part of the same write. Not a second call: a change that recorded
the new password and left the flag standing would send the account holder straight back to the
screen they just finished, every time.

To clear it without a password change:

```php
Password::clearChangeRequirement($user);
```

```bash
php artisan laranail::password.require-change --user=9d4c... --clear
```

## Expiry instead of a flag

```php
'policy' => ['maximum_age_days' => 90],
```

`Password::changeRequired()` then answers true for a password older than that. It is `null` by
default: forced rotation on a schedule is not current guidance (NIST SP 800-63B), so the
capability ships available and unused.

An account whose `set_at` is unknown is **not** treated as stale. A legacy or backfilled account
has no recorded date, and refusing it entry on the strength of a missing row is worse than
letting an old password stand one more sign-in. If you want those accounts flagged, flag them —
explicitly, with a reason — rather than relying on the absence of a date.

---
[← Docs index](../../README.md#documentation)
