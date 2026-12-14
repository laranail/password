<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Simtabi\Laranail\Package\Tools\Attributes\Destructive;

return new #[Destructive(consequence: 'this drops every archived password hash, so reuse is no longer refused')] class extends Migration
{
    public function up(): void
    {
        $name = $this->table();
        $schema = Schema::connection($this->connection());

        // Created only when absent, so running this twice, or against a database that already
        // holds the table, is safe.
        if ($schema->hasTable($name)) {
            return;
        }

        $schema->create($name, function (Blueprint $table): void {
            $table->id();

            // A morph by hand, NOT `$table->morphs('user')`.
            //
            // `morphs()` emits an unsignedBigInteger key, so an application whose users are
            // keyed by UUID or ULID cannot use this table at all. On MySQL and PostgreSQL the
            // insert fails outright; on SQLite, whose column types are advisory, it SUCCEEDS and
            // stores a silently truncated value — the first character of the UUID, read back as
            // an integer. That is the worst of the three outcomes: the archive appears to work,
            // every account whose id starts with the same character collides into one history,
            // and a test suite on the default SQLite connection is green throughout. A string key
            // is a few bytes wider per row and is correct on every driver and every key type.
            //
            // 64 covers a UUID (36), a ULID (26), an integer key or a slug, and keeps the
            // composite index inside InnoDB's 3072-byte limit. The length is a literal, not read
            // from config: a migration is frozen history and must not take a column type from
            // code that can change under it.
            $table->string('user_type');
            $table->string('user_id', 64);
            $table->index(['user_type', 'user_id']);

            // The archived hash, never a plaintext password. Long enough for bcrypt (60),
            // argon2id (~96) and any future algorithm Laravel's hasher gains.
            $table->string('password', 255);

            // How the archived password came to be, where it was known. Null for an entry
            // written before the package recorded it, or by a backfill.
            $table->string('origin', 16)->nullable();

            // When the archived password was SET — which is a different password from the one
            // the state table describes, and so a different date. `created_at` is when the row
            // was written, which is when the password stopped being current.
            $table->timestamp('set_at')->nullable();

            // Metadata, stamped on write, never a lookup key for this package's own queries. An
            // account belongs to one person whichever tenant context a request carries, and
            // keying reads on the tenant would give that person one history per tenant — which
            // is the same thing as giving them none.
            $table->string('tenant_id', 64)->nullable()->index();

            $table->timestamps();

            // The archive is read newest-first and pruned to a keep-N, so every query this
            // package makes is ordered by this pair. Named explicitly because the index exists
            // for the ORDER BY, not for a lookup, and an index nobody can attribute is an index
            // the next person drops.
            $table->index(['user_type', 'user_id', 'created_at'], 'laranail_password_history_recent_index');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection())->dropIfExists($this->table());
    }

    private function table(): string
    {
        $table = config('laranail.password.history.table', 'laranail_password_history');

        return is_string($table) ? $table : 'laranail_password_history';
    }

    private function connection(): ?string
    {
        $connection = config('laranail.password.connection');

        return is_string($connection) ? $connection : null;
    }
};
