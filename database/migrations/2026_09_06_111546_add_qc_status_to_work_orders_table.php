<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            // e.g. SQLite in CI, where constraints can't be dropped with raw SQL.
            $this->rebuildStatusColumn(['draft', 'released', 'in_progress', 'qc', 'completed', 'cancelled']);

            return;
        }

        DB::statement('ALTER TABLE work_orders DROP CONSTRAINT work_orders_status_check');
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_status_check CHECK (status IN ('draft', 'released', 'in_progress', 'qc', 'completed', 'cancelled'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE work_orders SET status = 'in_progress' WHERE status = 'qc'");

        if (DB::getDriverName() !== 'pgsql') {
            $this->rebuildStatusColumn(['draft', 'released', 'in_progress', 'completed', 'cancelled']);

            return;
        }

        DB::statement('ALTER TABLE work_orders DROP CONSTRAINT work_orders_status_check');
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_status_check CHECK (status IN ('draft', 'released', 'in_progress', 'completed', 'cancelled'))");
    }

    /**
     * @param  list<string>  $statuses
     */
    private function rebuildStatusColumn(array $statuses): void
    {
        Schema::table('work_orders', function (Blueprint $table) use ($statuses): void {
            $table->enum('status', $statuses)->default('draft')->change();
        });
    }
};
