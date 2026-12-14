# Architecture

The layers, why two packages became one, and what was deliberately left out.

## Why the merge

`laranail/password-tools` scored and generated passwords. `laranail/password-history` recorded
and refused reused ones. Each had its own config key, its own policy, and its own idea of what
an acceptable password was — and nothing made the two agree.

The failure that argument rests on is not hypothetical. A generator configured for twelve
characters and a rule configured for fourteen is a broken account-creation screen, and the
person creating the account is who finds out. Merging them means one `PasswordPolicy`, read by
the rule and the generator alike, with a test asserting that every password the generator
produces passes the rule in the same process.

The second reason is `keep`. Reuse checking is a cost — one deliberately-slow hash verification
per remembered password, per submission — and that cost belongs beside the policy that incurs
it, not in a separate package's separate config file.

## Layers

```
src/
├── Domain/           no Laravel container, no facades, no Eloquent
│   ├── ValueObjects/   Keep, HashedPassword, Score, PasswordRecipe, WordList, …
│   ├── Contracts/      PasswordScorer, HistoryRepository, StateRepository, TenantResolver
│   ├── Policy/         PasswordPolicy
│   ├── Services/       PasswordFactory, PassphraseFactory, ReuseChecker, PasswordChangeRecorder
│   └── Exceptions/
├── Builders/         fluent, immutable, clone-on-write
├── Scorers/          ZxcvbnScorer — the one engine, behind the contract
├── Eloquent/         models, repositories, the HasPassword trait
├── Rules/            StrongPassword, UnusedPassword
├── Http/             the opt-in meter controller
├── Commands/         four Artisan commands
├── Tenancy/          resolvers
└── Providers/        the one service provider
```

`Domain/` may import `Illuminate\Contracts\*` — this is a Laravel package and wrapping the
framework's own contracts to look framework-agnostic adds a layer with one implementation. What
it may not do is call a facade or a global helper, reach for the container, or touch Eloquent.
Collaborators arrive in constructors.

There are two exemptions from that, both stated rather than globbed away:

- `Providers/` is where config and the `Route` facade belong. That is what having a provider is
  for.
- `Eloquent/Concerns/HasPassword` resolves the manager from the container, because an Eloquent
  model is built by the framework from a database row and a trait on one has no constructor to
  inject into — the same reason Laravel's own `Notifiable` and `SoftDeletes` do it. It is kept
  to a single method, and the exemption is an inline marker on that line carrying its reason,
  so a reader of the line can see it.

A test fails on any other facade or service-locating call in `src/`.

## Illegal states are unrepresentable

Each value object replaces a raw `int`, `string` or nullable the two packages passed around, and
each refusal is a defect one of them shipped:

| Type | Refuses | What it cost before |
|---|---|---|
| `Keep` | negative, over 100, non-numeric | a negative keep reached `skip($keep)` on a descending query and deleted the **entire** archive — exit code 0, "pruned" |
| `HashedPassword` | empty string | an empty hash means "no password anyone can match", read as "no password recorded" |
| `PasswordSnapshot` | being null | a `?bool` with three readings — true, false, and "the column is not there" |
| `PasswordRecipe` | length below class count, empty class set | a recipe that could not include every class it promised |
| `PassphraseRecipe` | fewer than four words | three words is 38.8 bits |
| `WordList` | fewer than 1,024 entries | a truncated list still produces passphrases, just weaker ones |

`HashedPassword` deliberately has no `__toString()`. Without one a hash cannot reach a log line,
an exception message or a JSON body through interpolation — the reader has to ask for `->hash`,
which is a decision rather than an accident. No exception in this package carries a plaintext
password in its message, and `#[SensitiveParameter]` marks the parameters that receive one so a
stack trace redacts them.

## Writes

One password change is one transaction. The archive row and the state row commit together, and
the test for it forces the state write to fail and asserts the archive row is gone. The window
between two separate transactions has two bad outcomes, neither of which is a crash:

- fail after the archive — `change_required_at` still set, so the account holder is told to
  change a password they just changed, on every sign-in;
- fail after the state — the outgoing password was never archived, so the reuse check silently
  stops covering it.

The state row is written through an **upsert** against a unique index, not a read-then-write: a
double-submitted form is two requests, and a check-then-insert has a window in which the other
one inserts.

The archive write is idempotent on the hash, so a model event that fires twice does not consume
two of the remembered slots — duplicates would shorten the window the reuse check covers by
exactly the number of duplicates, and nothing would report it.

## State lifetime

| Binding | Lifetime | Why |
|---|---|---|
| `Zxcvbn`, `WordList`, `PasswordFactory`, `PassphraseFactory` | `singleton` | derived from the process: a word list and a matcher set, neither request-specific |
| repositories, `ReuseChecker`, `PasswordChangeRecorder`, `PasswordPolicy`, `PasswordManager` | `scoped` | hold a connection or a resolved tenant, so they must not survive a request under Octane or a queue worker |
| `StrongPassword`, `UnusedPassword` | `bind` | each validation gets its own, because `->for()` and `->atLeast()` narrow one |

The model table names are process-derived and set once while the provider boots. The snapshot is
memoised per model instance — the trait this replaces re-queried on every accessor, so a list of
fifty accounts asking three questions made 150 queries instead of 50.

## What was deliberately left out

An unused extension point is a finding, not foresight, so these were written and removed, or
never written:

- **A `StrengthEvaluator` service.** Nothing called it — the rule injects `PasswordScorer`
  directly, and a wrapper over one contract with one implementation is a file to read on the way
  to the file that does the work.
- **`RandomSource`, `Clock` and `PasswordHasher` abstractions.** One implementation each.
  `random_int()` is the CSPRNG, and `CarbonImmutable::now()` is already the framework's seam —
  `setTestNow()` is what the expiry tests drive.
- **`PasswordManager::resolveTenantUsing()`.** Written, then removed: the repositories take the
  resolver in their constructors, so nothing read the hook.
- **A class alias for the facade.** `aliases` is a flat global map the application owns, and
  Laravel's own password-broker facade is already called `Password`. Claiming the name would
  shadow it for every file in the application that does not import one explicitly.
- **A shim for the two retired packages.** The owner asked for complete replacements, not
  deprecations — see [upgrading](upgrading.md).

## Naming

Every public name carries the vendor and the slug, because these are flat host-owned registries
where a second claimant silently replaces the first rather than colliding loudly, and `password`
is about as plausible a collision as a slug gets.

| Surface | Shape |
|---|---|
| Config key | `laranail.password` |
| Commands | `laranail::password.<command>` |
| Views and translations | `laranail/password::` |
| Blade prefix | `laranail-password::` |
| Route names | `laranail-password.<name>` |
| Publish tags | `laranail::password-<suffix>` |

The separators differ because each registry parses its key differently, not by taste. Commands
take `::` because Symfony resolves an exact name before splitting on `:`. Views and translations
take a slash because Laravel interpolates the namespace into the override path. Blade component
tags cannot take a slash at all — `ComponentTagCompiler` captures the name with `[\w\-\:\.]`,
so `<x-laranail/password::x />` truncates and renders as literal text with no error.

The guard reads the **live** registries rather than the provider's source, so it survives a
refactor of the registration code.

---
[← Docs index](../README.md#documentation)
