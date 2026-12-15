<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Simtabi\Laranail\Password\Domain\ValueObjects\PasswordOrigin;

/**
 * One archived password hash.
 *
 * `$fillable` is explicit, where the model this replaces used `$guarded = []`. An
 * archive row is written from one place in this package and never from request data, so
 * an open guard bought nothing and left `id`, `created_at` and `tenant_id` writable by
 * any consumer that passed an array through — including a consumer that meant to pass
 * request data somewhere else entirely.
 *
 * @property int $id
 * @property string $user_type
 * @property string $user_id
 * @property string $password
 * @property PasswordOrigin|null $origin
 * @property \Illuminate\Support\Carbon|null $set_at
 * @property string|null $tenant_id
 * @property \Illuminate\Support\Carbon $created_at
 */
final class PasswordHistoryEntry extends Model
{
    public const string DEFAULT_TABLE = 'laranail_password_history';

    /**
     * Process-lifetime, set once from config by the service provider.
     *
     * Config is process-scoped, so a static derived from it has the same lifetime and is
     * safe under Octane and queue workers — unlike anything derived from a request,
     * user or tenant, which must never live here. The alternative, a `config()` call
     * inside `getTable()`, is the Laravel-package habit and is a hidden dependency: it
     * ties the model to a booted framework and is invisible in every signature.
     */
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
        'password',
        'origin',
        'set_at',
        'tenant_id',
    ];

    /**
     * Hidden from every array and JSON rendering of this model.
     *
     * A hash is not a password, but it is the input to an offline attack, and an archive
     * row serialised into an API response or a log line hands over every password the
     * account has ever had — bounded only by how fast the attacker can hash.
     */
    protected $hidden = ['password'];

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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'origin'     => PasswordOrigin::class,
            'set_at'     => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
