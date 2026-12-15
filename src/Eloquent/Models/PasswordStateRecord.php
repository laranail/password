<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordSnapshot;

/**
 * The one row describing an account's current password.
 *
 * @property int $id
 * @property string $user_type
 * @property string $user_id
 * @property PasswordOrigin|null $origin
 * @property \Carbon\CarbonImmutable|null $set_at
 * @property \Carbon\CarbonImmutable|null $change_required_at
 * @property string|null $change_required_reason
 * @property string|null $tenant_id
 */
final class PasswordStateRecord extends Model
{
    public const string DEFAULT_TABLE = 'laranail_password_states';

    /** Process-lifetime, from config, set by the provider. See {@see PasswordHistoryEntry}. */
    private static ?string $tableName = null;

    /**
     * The connection both of this package's tables live on, or null for the default.
     *
     * Same lifetime and same reason as $tableName. This has to exist: the recorder opens
     * its transaction on the connection the provider reads from this very key, so a model
     * that resolved the default instead would be written to outside that transaction --
     * the two-table write would not be atomic, and the rows would be in a database the
     * configured connection never sees.
     */
    private static ?string $connectionName = null;

    protected $fillable = [
        'user_type',
        'user_id',
        'origin',
        'set_at',
        'change_required_at',
        'change_required_reason',
        'tenant_id',
    ];

    public static function resolveTableUsing(string $table): void
    {
        self::$tableName = $table;
    }

    public static function resolveConnectionUsing(?string $connection): void
    {
        self::$connectionName = $connection;
    }

    public function getTable(): string
    {
        return self::$tableName ?? self::DEFAULT_TABLE;
    }

    public function getConnectionName(): ?string
    {
        return self::$connectionName ?? parent::getConnectionName();
    }

    /** @return MorphTo<Model, $this> */
    public function user(): MorphTo
    {
        return $this->morphTo();
    }

    /** The row as the value object every reader downstream works with. */
    public function toSnapshot(): PasswordSnapshot
    {
        return new PasswordSnapshot(
            setAt: $this->set_at,
            origin: $this->origin,
            changeRequiredAt: $this->change_required_at,
            changeRequiredReason: $this->change_required_reason,
            tenantId: $this->tenant_id,
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'origin'             => PasswordOrigin::class,
            'set_at'             => 'immutable_datetime',
            'change_required_at' => 'immutable_datetime',
            'created_at'         => 'immutable_datetime',
            'updated_at'         => 'immutable_datetime',
        ];
    }
}
