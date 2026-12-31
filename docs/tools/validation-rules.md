# Validation rules

`StrongPassword`, `UnusedPassword`, and the bridge into `laranail/validation`.

Both are resolved from the container, never constructed with `new`: they take their scorer,
translator, hasher, repositories and policy in their constructors, so `new StrongPassword()`
gives them none of those.

## StrongPassword

```php
use Simtabi\Laranail\Password\Rules\StrongPassword;

$request->validate([
    'password' => ['required', 'confirmed', app(StrongPassword::class)],
]);
```

| Method | Effect |
|---|---|
| `atLeast(int)` | override the policy's score floor for this field |
| `minimumLength(int)` | override the policy's length floor |
| `against(array)` | score against other fields on the same form |

```php
app(StrongPassword::class)->atLeast(4)->against(['name', 'email'])
```

`against()` names **fields**, not values. The rule implements `DataAwareRule`, so the validator
hands it the payload and it reads those keys. Read [scoring](scoring.md) before relying on it:
the bundled engine penalises an exact match and nothing else.

Failures are emitted in order — type, then length, then score — so the message names the first
thing wrong rather than the last:

| Key | When |
|---|---|
| `must_be_a_string` | the value is not a string |
| `too_short` | below the length floor |
| `too_weak` | below the score floor, with no engine feedback to show |
| the engine's own feedback | below the score floor, with feedback |

**A non-string fails rather than passing.** A rule that returns without calling `$fail` has
*accepted* the value, so the package this replaces let `password[]=x` satisfy it outright.

**An empty or absent value is left to `required`.** Laravel skips non-implicit rules for empty
values, so `''` never reaches the rule at all — the same as Laravel's own `Password` rule. This
is not the bypass above: that one *received* a value and accepted it. Pair the rule with
`required`, or with `nullable` if the field is genuinely optional. Making it implicit would
break `nullable` for every consumer.

## UnusedPassword

```php
use Simtabi\Laranail\Password\Rules\UnusedPassword;

app(UnusedPassword::class)->for($request->user())
```

| Method | Effect |
|---|---|
| `for(Authenticatable)` | the account whose history to check |
| `forNewAccount()` | there is no account yet — registration |
| `keeping(int)` | override the policy's `keep` for this field |
| `guard(string)` | which guard to read the signed-in account from, at validation time; nobody signed in on it throws |

Given neither `for()` nor `forNewAccount()`, it reads the signed-in account from the guard. With
no signed-in account either, it throws `MissingPasswordSubject`. A reuse rule that cannot
identify whose history to check and returns success is a check that is not happening, which is
worse than an exception because nothing reports it.

**It never reads an account from the submitted data.** It cannot: it does not implement
`DataAwareRule`, so the validator never hands it the payload and there is no `$this->data` for a
later edit to reach into. That is a stronger guarantee than a test, because it holds for inputs
nobody thought to submit — and it is asserted structurally for exactly that reason.

**The password currently in force is always refused**, even with `keep` at 0. "Change your
password" that accepts the same password is not a change, and an empty archive is a statement
about history, not about the present.

**The archive scan does not short-circuit.** It verifies against every remembered hash even
after a match, because stopping early makes the response time a function of *where* in the
history the match was — a timing oracle over the account's own password history.

## The bridge into laranail/validation

If `laranail/validation` is installed, two macros are registered on its `password()` builder:

```php
use Simtabi\Laranail\Validation\Rules\Password as PasswordRule;

PasswordRule::make()->strength()->notReused();
```

Both are registered behind `class_exists`, detected once while the provider boots rather than
probed per call, so the dependency stays a `suggest` rather than a `require`.


## Through the fluent builder

With `laranail/validation` installed, its `password()` node gains both rules:

```php
FluentRule::password()->strength(4);
FluentRule::password()->notReused();                      // the signed-in account
FluentRule::password()->notReused(newAccount: true);       // a registration form
```

`notReused()` resolves the signed-in account from the guard. A registration form has no
account to check against and says so with `newAccount: true`; without it the rule refuses
rather than passing, because a reuse check that quietly skipped itself is the worse failure.

---
[← Docs index](../../README.md#documentation)
