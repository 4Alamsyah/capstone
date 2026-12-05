<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            // 'pph23' | 'pph_final' | null. Rate is a snapshot taken when the invoice is saved.
            $table->string('pph_type', 20)->nullable()->after('tax_amount');
            $table->decimal('pph_rate', 5, 2)->default(0)->after('pph_type');
            $table->decimal('pph_amount', 15, 2)->default(0)->after('pph_rate');
        });

        foreach (['pph23_rate' => '2', 'pph_final_rate' => '1.7'] as $key => $value) {
            DB::table('app_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now()]);
            Cache::forget("app_setting.{$key}");
        }
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn(['pph_type', 'pph_rate', 'pph_amount']);
        });

        DB::table('app_settings')->whereIn('key', ['pph23_rate', 'pph_final_rate'])->delete();
    }
};
