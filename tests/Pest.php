<?php

declare(strict_types=1);

use Simtabi\Laranail\Password\Tests\TestCase;
use Simtabi\Laranail\Password\Tests\MeterTestCase;
use Simtabi\Laranail\Password\Tests\ConnectionTestCase;

/*
|--------------------------------------------------------------------------
| One harness per directory
|--------------------------------------------------------------------------
|
| Pest binds exactly one test case to a path, and a file-level `uses()` inside a bound
| directory is rejected rather than merged — so a suite needing different boot-time config
| gets its own directory rather than a `beforeEach`, which runs after the application is
| already up and cannot affect what a provider registered while booting.
|
| tests/Meter runs with the strength-meter endpoint switched on, and tests/Connection with
| both tables on a second database connection; everything else runs with the package's
| shipped defaults, so a test that forgets to enable something sees what a consumer sees.
|
*/

require_once __DIR__ . '/Helpers.php';

uses(TestCase::class)->in(__DIR__ . '/Architecture', __DIR__ . '/Feature', __DIR__ . '/Unit');
uses(MeterTestCase::class)->in(__DIR__ . '/Meter');
uses(ConnectionTestCase::class)->in(__DIR__ . '/Connection');
