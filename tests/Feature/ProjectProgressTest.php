<?php

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Part;
use App\Models\User;
use App\Models\WorkCenter;
use App\Models\WorkOrder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function projectWithWorkOrder(string $code = 'PRJ-2026-00001'): array
{
    $fg = Part::query()->create(['part_number' => 'FG-P1', 'name' => 'Panel', 'description' => null, 'selling_price' => 0]);
    $material = Part::query()->create(['part_number' => 'MT-P1', 'name' => 'Plate', 'description' => null, 'selling_price' => 0]);
    $center = WorkCenter::query()->create(['code' => 'WC-1', 'name' => 'Welding']);

    $bom = Bom::query()->create(['part_id' => $fg->id, 'name' => 'Panel BOM', 'description' => null, 'is_active' => true]);

    $materialLine = BomItem::query()->create([
        'bom_id' => $bom->id,
        'line_type' => 'part',
        'component_part_id' => $material->id,
        'quantity' => 2,
        'sort_order' => 1,
    ]);
    $operationLine = BomItem::query()->create([
        'bom_id' => $bom->id,
        'parent_bom_item_id' => $materialLine->id,
        'line_type' => 'operation',
        'work_center_id' => $center->id,
        'quantity' => 1,
        'sort_order' => 2,
    ]);

    $workOrder = WorkOrder::query()->create([
        'wo_number' => 'MO-P-00001',
        'project_code' => $code,
        'bom_id' => $bom->id,
        'quantity' => 10,
        'status' => 'in_progress',
        'scheduled_date' => now()->addWeek()->toDateString(),
    ]);

    return [$workOrder, $materialLine, $operationLine];
}

test('check sheet stores per-line progress with photos and updates project percentage', function () {
    Storage::fake('public');
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    [$workOrder, $materialLine, $operationLine] = projectWithWorkOrder();

    $response = $this->actingAs($user)->post(route('projects.progress.store', 'PRJ-2026-00001'), [
        'notes' => 'Cek lapangan pagi',
        'lines' => [
            ['work_order_id' => $workOrder->id, 'bom_item_id' => $materialLine->id, 'progress_percent' => 50, 'qty_done' => 10],
            ['work_order_id' => $workOrder->id, 'bom_item_id' => $operationLine->id, 'progress_percent' => 100],
        ],
        'photos' => [UploadedFile::fake()->image('welding.jpg')],
    ]);

    $response->assertRedirect()->assertSessionHas('success');

    $this->assertDatabaseCount('project_progress_lines', 2);
    $this->assertDatabaseCount('project_progress_photos', 1);
    Storage::disk('public')->assertExists(\App\Models\ProjectProgressPhoto::first()->path);

    $this->actingAs($user)->get(route('projects.show', 'PRJ-2026-00001'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('projects/Show')
            ->where('project.progress_percent', 75)
            ->has('reports', 1)
            ->has('reports.0.photos', 1));

    $this->actingAs($user)->get(route('projects.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('projects/Index')
            ->where('projects.0.progress_percent', 75));
});

test('latest submission wins for a line and completed work order counts as 100 percent', function () {
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    [$workOrder, $materialLine] = projectWithWorkOrder();

    foreach ([30, 60] as $percent) {
        $this->actingAs($user)->post(route('projects.progress.store', 'PRJ-2026-00001'), [
            'lines' => [['work_order_id' => $workOrder->id, 'bom_item_id' => $materialLine->id, 'progress_percent' => $percent]],
        ])->assertRedirect();
    }

    $this->actingAs($user)->get(route('projects.show', 'PRJ-2026-00001'))
        ->assertInertia(fn (Assert $page) => $page->where('workOrders.0.lines.0.progress_percent', 60));

    $workOrder->update(['status' => 'completed']);

    $this->actingAs($user)->get(route('projects.show', 'PRJ-2026-00001'))
        ->assertInertia(fn (Assert $page) => $page->where('project.progress_percent', 100));
});

test('non-image attachments and lines from another project are rejected', function () {
    Storage::fake('public');
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    [$workOrder, $materialLine] = projectWithWorkOrder();

    $this->actingAs($user)->post(route('projects.progress.store', 'PRJ-2026-00001'), [
        'lines' => [['work_order_id' => $workOrder->id, 'bom_item_id' => $materialLine->id, 'progress_percent' => 10]],
        'photos' => [UploadedFile::fake()->create('sheet.pdf', 100, 'application/pdf')],
    ])->assertSessionHasErrors('photos.0');

    $this->actingAs($user)->post(route('projects.progress.store', 'PRJ-OTHER'), [
        'lines' => [['work_order_id' => $workOrder->id, 'bom_item_id' => $materialLine->id, 'progress_percent' => 10]],
    ])->assertNotFound();

    $this->assertDatabaseCount('project_progress_reports', 0);
});
