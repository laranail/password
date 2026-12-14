# Record a password change

So the reuse rule has something to check, and the state row says when and how.

The archive is written by you, not by a model observer the package installs. An observer firing
on every `saving` cannot tell a password change from any other save, and one that compares the
dirty attribute fires on a seeder, a factory and an import too.

## Where the password changes

```php
use Illuminate\Support\Facades\Hash;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;

$outgoing = $user->password;                     // the hash being replaced

$user->forceFill(['password' => Hash::make($new)])->save();

$user->recordPasswordChange($outgoing, PasswordOrigin::Chosen);
```

Read `$outgoing` **before** the save. After it, the model holds the new hash and the old one is
gone — and the call will quietly archive the new password instead, which makes the reuse rule
refuse the password the account is currently using as though it were a past one.

`PasswordOrigin::Generated` for a password the application produced, `Chosen` for one the person
typed. It is what `hasChosenPassword()` reads, which is how a "you are still on the password we
emailed you" prompt knows.

## A first password

```php
$user->recordPasswordChange(null, PasswordOrigin::Generated);
```

A null outgoing hash is a normal case, not a missing argument: there is nothing to archive, and
an account that never had a password cannot have reused it. The state row is still written.

## Through the facade

```php
use Simtabi\Laranail\Password\Facades\Password;

Password::recordChange($user, $outgoingHash, PasswordOrigin::Chosen);
Password::recordChange($user, $outgoingHash, PasswordOrigin::Chosen, Keep::of(10));
```

Both writes commit in one transaction. Both clear any outstanding change requirement, as part of
the same write rather than as a second call.

## Resetting a password

Laravel's broker does not know about this package, so hook its event:

```php
use Illuminate\Auth\Events\PasswordReset;

Event::listen(function (PasswordReset $event): void {
    $event->user->recordPasswordChange(null, PasswordOrigin::Chosen);
});
```

The outgoing hash is `null` here because the broker has already replaced it by the time the event
fires. To archive it, read it in the controller before calling the broker.

## If you want an observer anyway

Put it in your application, where it can know what your application means by a password change:

```php
final class UserObserver
{
    public function updating(User $user): void
    {
        if (! $user->isDirty('password')) {
            return;
        }

        $user->recordPasswordChange(
            $user->getOriginal('password'),
            PasswordOrigin::Chosen,
        );
    }
}
```

`updating`, not `updated`: `getOriginal()` still holds the outgoing hash. The archive write is
idempotent on the hash, so an observer that fires twice does not consume two remembered slots.

---
[← Docs index](../../README.md#documentation)
