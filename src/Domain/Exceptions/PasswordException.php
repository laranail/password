<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Exceptions;

/**
 * Every exception this package throws implements this, so a consumer can catch the
 * package without catching the world and without naming each class.
 *
 * Implementations MUST NOT carry a plaintext password in their message. The whole
 * point of a typed exception here is that it can be reported, logged and rendered;
 * anything a message holds goes wherever the report goes.
 */
interface PasswordException {}
