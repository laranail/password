<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Tests\Fixtures;

use Carbon\CarbonImmutable;
use RuntimeException;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Password\Domain\Contracts\HistoryRepository;
use Simtabi\Laranail\Password\Domain\ValueObjects\HashedPassword;
use Simtabi\Laranail\Password\Domain\ValueObjects\Keep;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;

/** An archive that cannot be read — a dropped table, an unreachable connection. */
final class ThrowingHistoryRepository implements HistoryRepository
{
    public function record(
        Authenticatable $user,
        HashedPassword $hash,
        Keep $keep,
        ?PasswordOrigin $origin = null,
    ): void {
        throw new RuntimeException('archive unreachable');
    }

    /** @return list<HashedPassword> */
    public function recent(Authenticatable $user, Keep $keep): array
    {
        throw new RuntimeException('archive unreachable');
    }

    /** @return list<CarbonImmutable> */
    public function changedAt(Authenticatable $user, Keep $keep): array
    {
        throw new RuntimeException('archive unreachable');
    }

    public function prune(Authenticatable $user, Keep $keep): int
    {
        throw new RuntimeException('archive unreachable');
    }

    public function forget(Authenticatable $user): void
    {
        throw new RuntimeException('archive unreachable');
    }
}
