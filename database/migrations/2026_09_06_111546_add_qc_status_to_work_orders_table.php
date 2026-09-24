<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE work_orders DROP CONSTRAINT work_orders_status_check');
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_status_check CHECK (status IN ('draft', 'released', 'in_progress', 'qc', 'completed', 'cancelled'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE work_orders SET status = 'in_progress' WHERE status = 'qc'");
        DB::statement('ALTER TABLE work_orders DROP CONSTRAINT work_orders_status_check');
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT work_orders_status_check CHECK (status IN ('draft', 'released', 'in_progress', 'completed', 'cancelled'))");
    }
};
