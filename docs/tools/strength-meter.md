# Strength meter

An opt-in JSON endpoint that scores a password without storing or echoing it.

```json
POST /laranail/password/meter
{ "password": "...", "context": ["Dana Okonjo", "dana@example.test"] }

{ "score": 3, "minimum": 3, "acceptable": true, "feedback": ["Add another word or two."] }
```

## It is off by default

```php
'meter' => ['enabled' => true],
```

An unauthenticated endpoint that receives passwords is opt-in. A package that registered one for
every application installing it for the validation rules would be adding an attack surface
nobody asked for, and most applications score client-side or on submit.

## The throttle cannot be configured away

```php
'meter' => [
    'middleware' => ['web'],
    'throttle'   => '20,1',
],
```

The throttle is appended **after** your middleware list rather than being part of it, so editing
the list cannot remove the rate limit. An unthrottled meter is an oracle: it scores candidate
passwords against the victim's own policy, for free, as fast as the network allows — and a
policy is a filter, so knowing which candidates pass it narrows an offline attack.

A test exhausts the limit and asserts a 429, rather than only asserting the middleware string is
registered. One proves it is configured; the other proves the framework acts on it.

## It never echoes the password

The response carries the score, the policy floor, whether the password clears it, and translated
feedback. It does not carry the password, and a test asserts that against the **whole** response
body rather than its documented keys — a field added later that happened to carry the password
back would pass a structure assertion.

Nothing is logged and nothing is stored. The password exists for the length of one scoring call.

## Context

`context` is read only from that key, and only its string entries: the first ten, each cut to 256 characters. An endpoint that fed its
whole request body to the scorer would let a caller put arbitrary strings into the scoring
context. Read [scoring](scoring.md) before relying on it: the bundled engine penalises an exact
match and nothing else.

## Authenticating it

```php
'meter' => ['middleware' => ['web', 'auth']],
```

Worth doing if the meter is only ever used behind a sign-in — a change form rather than a
registration form. The throttle still applies on top.

## The route name

`laranail-password.meter`. A hyphen, not `::`, because a route name sits in the same flat
registry as everything else and the family's shape for it is `laranail-<slug>.<name>`.

```php
route('laranail-password.meter');
```

---
[← Docs index](../../README.md#documentation)
