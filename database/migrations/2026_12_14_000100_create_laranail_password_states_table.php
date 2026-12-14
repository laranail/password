<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Simtabi\Laranail\Package\Tools\Attributes\Destructive;

return new #[Destructive(consequence: 'this drops the password state, including every forced-change flag')] class extends Migration
{
    public function up(): void
    {
        $name = $this->table();
        $schema = Schema::connection($this->connection());

        if ($schema->hasTable($name)) {
            return;
        }

        $schema->create($name, function (Blueprint $table): void {
            $table->id();

            // A string key for the same reason as the history table: `morphs()` would lock the
            // package to integer-keyed users, and would fail SILENTLY on SQLite. See that
            // migration's note.
            $table->string('user_type');
            $table->string('user_id', 64);

            // One row per account. The unique index IS the cardinality — the repository upserts
            // against it rather than reading first, because a read-then-write is a race and two
            // password changes in the same second must not be able to produce two rows.
            //
            // `tenant_id` is deliberately NOT in this index. NULL is not equal to NULL in a
            // unique index (standard SQL; MySQL has no NULLS NOT DISTINCT, PostgreSQL only since
            // 15), so including the nullable column would accept unlimited duplicate rows for the
            // default non-tenant installation — the common case, and the one nobody would think
            // to test. Measured 2026-12-11 on the package this replaces: three identical inserts
            // with a NULL tenant were all accepted by UNIQUE (tenant_id, user_type, user_id).
            //
            // The repository's upsert names ('user_type', 'user_id') as its conflict target, so
            // this index and that call site must agree. On SQLite and PostgreSQL they are forced
            // to: changing this index makes every write fail loudly with "ON CONFLICT clause does
            // not match any PRIMARY KEY or UNIQUE constraint". On MySQL it is NOT forced — `ON
            // DUPLICATE KEY UPDATE` ignores the stated columns and uses whatever unique keys
            // exist — so there the same mistake silently duplicates rows. That asymmetry is why
            // the index is pinned by a test rather than left to the driver.
            $table->unique(['user_type', 'user_id'], 'laranail_password_states_account_unique');

            // Metadata, stamped on write. See the history table's note.
            $table->string('tenant_id', 64)->nullable()->index();

            // When the CURRENT password was set, and where it came from. Null means nobody
            // recorded it, which is what a legacy or backfilled account is — and why the expiry
            // check treats null as "not shown to be stale" rather than locking the account out.
            $table->timestamp('set_at')->nullable();
            $table->string('origin', 16)->nullable();

            // The forced-change flag, and why. The reason is stored rather than announced in an
            // event and discarded, so the sign-in screen can say what it is asking for.
            $table->timestamp('change_required_at')->nullable();
            $table->string('change_required_reason')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection())->dropIfExists($this->table());
    }

    private function table(): string
    {
        $table = config('laranail.password.state.table', 'laranail_password_states');

        return is_string($table) ? $table : 'laranail_password_states';
    }

    private function connection(): ?string
    {
        $connection = config('laranail.password.connection');

        return is_string($connection) ? $connection : null;
    }
};
