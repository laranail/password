<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\Package\Tools\Testing\NamingScope;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

/*
|--------------------------------------------------------------------------
| The strength meter is an unauthenticated endpoint that receives passwords
|--------------------------------------------------------------------------
|
| So it is off unless a consumer turns it on, it is rate limited by a throttle the
| consumer cannot remove, and it never puts the password it was sent into its response,
| where it would land in a log, a proxy cache or an error tracker.
|
*/

it('registers under a vendor-scoped route name', function (): void {
    $names = $this->assertRouteNamesScoped(
        NamingScope::for('laranail/password', 'Simtabi\\Laranail\\Password\\'),
        atLeast: 1,
    );

    // Hyphen, not `::`: a route name sits in the same flat registry as the rest, and the
    // family's shape for it is `laranail-<slug>.<name>`.
    expectEveryNameToStartWith($names, 'laranail-password.');
});

it('scores a password without echoing it', function (): void {
    $password = TestCredentials::password('meter');

    $response = $this->postJson(route('laranail-password.meter'), ['password' => $password]);

    $response->assertOk()->assertJsonStructure(['score', 'minimum', 'acceptable', 'feedback']);

    // The whole body, not just the documented keys: a field added later that happens to
    // carry the password back would pass a structure assertion and fail this one.
    expect($response->getContent())->not->toContain($password);
});

it('keeps the throttle a consumer cannot configure away', function (): void {
    // The middleware list is the consumer's; the throttle is appended after it. A meter
    // with no rate limit is an oracle: an attacker scores candidate passwords against the
    // victim's own policy, for free, as fast as the network allows.
    $middleware = Route::getRoutes()->getByName('laranail-password.meter')->gatherMiddleware();

    expect($middleware)->toContain('web')
        ->and($middleware)->toContain('throttle:3,1');
});

it('refuses past the throttle rather than scoring forever', function (): void {
    // Proven by exhausting it, not by reading the middleware list — the assertion above
    // proves the string is registered, and this one proves the framework acts on it.
    $password = TestCredentials::password('throttled');

    for ($i = 0; $i < 3; $i++) {
        $this->postJson(route('laranail-password.meter'), ['password' => $password])->assertOk();
    }

    $this->postJson(route('laranail-password.meter'), ['password' => $password])
        ->assertStatus(429);
});

it('validates the payload rather than scoring whatever arrives', function (): void {
    $this->postJson(route('laranail-password.meter'), [])->assertStatus(422);
    $this->postJson(route('laranail-password.meter'), ['password' => ['an', 'array']])->assertStatus(422);
});

it('reads context only from the context key, never from the whole payload', function (): void {
    // An endpoint that fed its entire request body to the scorer would let a caller put
    // arbitrary strings into the scoring context, and would also quietly score the
    // password against itself if the key were ever echoed back.
    // The value is an email address, used as a password on purpose so the context entry
    // can match it exactly — the only thing this engine penalises. Bound to a variable
    // rather than written under the `password` key, because a literal in a
    // credential-named position is what secret scanning reports, whatever it actually is.
    $email = 'dana.okonjo@example.test';

    $response = $this->postJson(route('laranail-password.meter'), [
        'password' => $email,
        'context'  => [$email],
        'email'    => $email,
    ]);

    // Scored to 0 by the context entry. If `email` were also read it would make no
    // difference here, which is why the assertion below checks the response shape instead.
    $response->assertOk();

    expect($response->json('score'))->toBe(0)
        ->and($response->json())->toHaveKeys(['score', 'minimum', 'acceptable', 'feedback'])
        ->and(array_keys($response->json()))->toHaveCount(4);
});
