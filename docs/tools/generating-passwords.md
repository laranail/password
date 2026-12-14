# Generating passwords

The fluent builder, the character classes, and the guarantees each generated password carries.

```php
use Simtabi\Laranail\Password\Facades\Password;

Password::make()->generate();
```

`Password::make()` returns a `PasswordBuilder` seeded from the policy — so a password it
generates passes the same `StrongPassword` rule the application validates with. A test asserts
that in the same process, because it is the single clearest reason this package exists.

## The builder

| Method | Effect |
|---|---|
| `length(int)` | 4 to 4,096 characters |
| `only(CharacterClasses ...)` | replace the class set |
| `without(CharacterClasses ...)` | remove classes from the set |
| `withoutSymbols()` | for systems that reject them |
| `dropAmbiguous()` | remove `0O1lI\|` and the bracket family, for reading aloud |
| `atLeast(int)` | the score floor, 0 to 4 |
| `generate()` | one password |
| `generateMany(int)` | several |
| `recipe()` | the validated `PasswordRecipe`, for inspection |

Every method returns a **new** builder. The old builders returned `$this`, so narrowing a
shared base mutated the base itself and every later caller silently got the narrower settings —
a strength regression with no diff to find it in.

```php
$base = Password::make()->length(32);
$narrowed = $base->withoutSymbols()->length(8);

$base->recipe()->length;      // still 32
```

## What every password is guaranteed

**At least one character of every enabled class.** A guarantee, not an average: at length 16
over four classes a uniform draw omits symbols about one run in a hundred, which is the
difference between "include symbols" being a promise and being a tendency. The generator seeds
one character per class and fills the rest freely.

**Shuffled.** Without it, every password would open with one lowercase, one uppercase, one digit
and one symbol in recipe order — a four-character crib on every password the package ever
issued. The shuffle is Fisher–Yates drawing from `random_int()`.

**Drawn from a CSPRNG.** Every draw, including the shuffle, is `random_int()`. Not `rand()`,
`mt_rand()`, `array_rand()` or `shuffle()`, none of which are cryptographically secure and all
of which look identical in output.

## When it cannot

Validation happens when the recipe is built, not when a setter is called, so a narrowing chain
stays writable in any order — `->length(2)->only(Lowercase)` is a legitimate request and
rejecting the length eagerly would refuse a generatable password.

```php
Password::make()->length(3)->generate();
// InvalidPasswordRecipe: length 3 cannot hold one character of each of 4 classes
```

If the recipe is valid but cannot reach the score floor, the generator draws and rescores up to
64 times and then **throws**:

```php
Password::make()->length(4)->only(CharacterClasses::Lowercase)->atLeast(4)->generate();
// CouldNotGeneratePassword
```

A `RuntimeException`, not an `InvalidArgumentException`: the arguments were accepted, and what
failed is the outcome of running them. It throws rather than returning the best of its 64 draws,
because a floor that quietly degrades into advice is worse than no floor — and the caller is
usually about to hand the result to someone as their new password.

There is no deterministic repair step. Patching a drawn password to reach a score means writing
a second, undocumented generator whose output distribution nobody has analysed.

## Character classes

```php
use Simtabi\Laranail\Password\Domain\ValueObjects\CharacterClasses;

CharacterClasses::Lowercase;   // abcdefghijklmnopqrstuvwxyz
CharacterClasses::Uppercase;   // ABCDEFGHIJKLMNOPQRSTUVWXYZ
CharacterClasses::Digits;      // 0123456789
CharacterClasses::Symbols;
```

`dropAmbiguous()` filters `0O1lI|` and the quote and bracket characters out of every pool. If a
class were ever entirely ambiguous the generator would fall back to its unfiltered pool rather
than draw from nothing — unreachable with the classes as they stand, and the signature promises
a non-empty pool.

---
[← Docs index](../../README.md#documentation)
