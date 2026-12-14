<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Tests;

/**
 * A harness with the strength-meter endpoint switched on.
 *
 * Its own TestCase because the route is registered while the provider boots, so the
 * config has to be set before that — a `beforeEach` runs after the application is already
 * up and would leave the route unregistered while the test reported on it.
 */
abstract class MeterTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('laranail.password.meter.enabled', true);
        $app['config']->set('laranail.password.meter.throttle', '3,1');
    }
}
