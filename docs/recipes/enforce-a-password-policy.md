# Enforce a password policy

One policy, read by the rule that refuses a password and the generator that produces one.

## Set it

`config/laranail/password.php`:

```php
'policy' => [
    'minimum_score'    => 3,
    'minimum_length'   => 14,
    'keep'             => 5,
    'maximum_age_days' => null,
],
```

Check the combination against [scoring](../tools/scoring.md) before shipping it. Under the
bundled engine a random password's score is a function of length alone, so `minimum_length: 8`
with `minimum_score: 3` is a policy nothing generated can satisfy.

## Apply it

```php
use Simtabi\Laranail\Password\Rules\StrongPassword;
use Simtabi\Laranail\Password\Rules\UnusedPassword;

final class UpdatePasswordRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'current_password'],
            'password' => [
                'required',
                'confirmed',
                app(StrongPassword::class)->against(['name', 'email']),
                app(UnusedPassword::class)->for($this->user()),
            ],
        ];
    }
}
```

`app()`, not `new`. And give `UnusedPassword` an explicit subject on every form — a registration
form has no account yet and says so with `->forNewAccount()`, rather than letting the rule guess.

## Per-form overrides

```php
app(StrongPassword::class)->atLeast(4)->minimumLength(20)   // an admin account
app(UnusedPassword::class)->for($user)->keeping(10)
```

Each returns a rule narrowed for that field only. The policy is untouched.

## At runtime

```php
use Simtabi\Laranail\Password\Facades\Password;

Password::usePolicy(Password::policy()->withMinimumLength(16));
```

`PasswordPolicy` is immutable, so narrowing a policy you were handed cannot change it for
whoever handed it to you. `usePolicy()` replaces it for the rest of the request,
for the manager and for the `StrongPassword` and `UnusedPassword` rules resolved after it.

Note that rebinding `PasswordPolicy` in the container does **not** reach an already-resolved
manager — it is resolved once per request and holds its policy. Use `usePolicy()`.

## Generate against the same policy

```php
Password::make()->generate();
```

That is the guarantee two separate packages could not make to each other, and the reason they
were merged.

---
[← Docs index](../../README.md#documentation)
