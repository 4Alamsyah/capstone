<?php

use App\Models\Bom;
use App\Models\Part;
use App\Models\WorkOrder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('work orders accept the qc status', function () {
    $part = Part::query()->create(['part_number' => 'FG-QC', 'name' => 'QC Part', 'description' => null, 'selling_price' => 0]);
    $bom = Bom::query()->create(['part_id' => $part->id, 'name' => 'QC BOM', 'description' => null, 'is_active' => true]);

    $workOrder = WorkOrder::query()->create(['wo_number' => 'MO-QC-1', 'bom_id' => $bom->id, 'quantity' => 1, 'status' => 'qc']);

    expect($workOrder->fresh()->status)->toBe('qc');

});

test('postgres still rejects unknown work order statuses', function () {
    // SQLite (used by CI) can't keep the CHECK constraint when the column is rebuilt.
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The status CHECK constraint only exists on PostgreSQL.');
    }

    $part = Part::query()->create(['part_number' => 'FG-QC2', 'name' => 'QC Part 2', 'description' => null, 'selling_price' => 0]);
    $bom = Bom::query()->create(['part_id' => $part->id, 'name' => 'QC BOM 2', 'description' => null, 'is_active' => true]);

    expect(fn () => WorkOrder::query()->create(['wo_number' => 'MO-QC-2', 'bom_id' => $bom->id, 'quantity' => 1, 'status' => 'bogus']))
        ->toThrow(QueryException::class);
});
