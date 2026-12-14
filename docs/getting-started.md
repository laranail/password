# Getting started

From an installed package to a validated password, a generated one, and a recorded change.

## The policy is the single source of truth

One object decides what counts as acceptable, and both the rule and the generator read it:

```php
use Simtabi\Laranail\Password\Facades\Password;

Password::policy();   // minimumScore 3, minimumLength 12, keep 0, maximumAge null
```

That is the whole point of the merge. Two packages could each be configured correctly and
still disagree — a generator producing twelve-character passwords for a rule demanding
fourteen fails on the account-creation screen, and the account holder sees it, not you.

Change it in `config/laranail/password.php`, or at runtime:

```php
use Simtabi\Laranail\Password\Domain\Policy\PasswordPolicy;

Password::usePolicy(Password::policy()->withMinimumLength(16));
```

`PasswordPolicy` is immutable: every `with*()` returns a new instance, so narrowing a policy
you were handed cannot change it for whoever handed it to you.

## Validating

```php
use Simtabi\Laranail\Password\Rules\StrongPassword;

$request->validate([
    'password' => ['required', 'confirmed', app(StrongPassword::class)],
]);
```

`app()`, not `new`: the rule takes its scorer, translator and policy in its constructor, so
constructing it by hand gives it none of them.

Score it against the other fields on the same form, so a password built out of the person's
own name is refused:

```php
app(StrongPassword::class)->against(['name', 'email'])
```

Refuse a password the account has used before:

```php
use Simtabi\Laranail\Password\Rules\UnusedPassword;

app(UnusedPassword::class)->for($request->user())
```

On a registration form there is no account yet, and the rule says so rather than guessing:

```php
app(UnusedPassword::class)->forNewAccount()
```

Given neither, it checks the signed-in account; given no signed-in account either, it throws
`MissingPasswordSubject`. It never reads an account id out of the submitted data — it cannot,
because it does not implement `DataAwareRule` and so is never handed the payload.

## Generating

```php
Password::make()->generate();                              // the policy's own floor
Password::make()->length(24)->generate();
Password::make()->length(20)->dropAmbiguous()->generate(); // no 0/O/1/l/I, for reading aloud
Password::make()->generateMany(10);
```

Every generated password contains at least one character of every enabled class — a guarantee,
not an average — and the result is shuffled, so the seeded characters are not a crib at the
front of every password you ever issue.

If the recipe cannot meet the policy, the generator throws `CouldNotGeneratePassword` rather
than returning the best of its attempts. A floor that quietly degrades into advice is worse
than no floor.

## Passphrases

```php
Password::passphrase()->words(6)->separator('-')->generate();
Password::passphrase()->words(6)->entropyBits();   // 77.5
```

Fewer than four words is refused: three words from the bundled EFF list is 38.8 bits, inside
reach of an offline attack on a fast hash.

## Recording a change

The reuse rule has nothing to check until something records what the account used to have.
Add the trait to your authenticatable model:

```php
use Simtabi\Laranail\Password\Eloquent\Concerns\HasPassword;

class User extends Authenticatable
{
    use HasPassword;
}
```

Then, where the password changes:

```php
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;

$outgoing = $user->password;        // the hash being replaced
$user->forceFill(['password' => Hash::make($new)])->save();

$user->recordPasswordChange($outgoing, PasswordOrigin::Chosen);
```

Both writes — the archive row and the state row — commit in one transaction. Splitting them
has two silent outcomes: an account told to change a password it just changed, on every
sign-in; or an outgoing password that was never archived, so the reuse check stops covering it.

The archive is empty by default (`keep` is 0), which still refuses the password currently in
force. Set `keep` to remember more. [History and reuse](tools/history-and-reuse.md) covers the
cost: each remembered password is one more deliberately-slow hash verification per submission.

---
[← Docs index](../README.md#documentation)
