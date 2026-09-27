<?php

namespace Database\Seeders;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Part;
use App\Models\WorkCenter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PanelBomSeeder extends Seeder
{
    /**
     * Builds one BOM per FG panel (seeded by PanelPartSeeder), consuming the
     * matching raw-material parts plus a standard fabrication/assembly/QC/packing
     * operation routing through the existing work centers.
     */
    public function run(): void
    {
        $parts = Part::query()->get()->keyBy('part_number');
        $workCenterIds = WorkCenter::pluck('id', 'name');

        // Full routing nested under the enclosure (MAT-003) - the last steps that
        // finish the whole panel, not just that one material.
        $routingOperations = [
            ['work_center' => 'W1', 'notes' => 'Cutting & fabrikasi body panel'],
            ['work_center' => 'ASSY', 'notes' => 'Perakitan komponen & wiring'],
            ['work_center' => 'FINAL INSPECTION', 'notes' => 'Uji fungsi & QC'],
            ['work_center' => 'PACKING', 'notes' => 'Packing & pengiriman'],
        ];

        // A material can't exist in a BOM without at least one process of its own.
        // This maps every material part number to the operation(s) performed on it.
        $materialOperations = [
            'MAT-001' => [['work_center' => 'W1', 'notes' => 'Cutting & bending plat besi 2mm']],
            'MAT-002' => [['work_center' => 'W1', 'notes' => 'Cutting & bending plat besi 1.2mm']],
            'MAT-004' => [['work_center' => 'ASSY', 'notes' => 'Pasang & wiring MCB']],
            'MAT-005' => [['work_center' => 'ASSY', 'notes' => 'Pasang & wiring MCCB']],
            'MAT-006' => [['work_center' => 'ASSY', 'notes' => 'Pasang & wiring kontaktor']],
            'MAT-007' => [['work_center' => 'ASSY', 'notes' => 'Pasang & wiring relay kontrol']],
            'MAT-008' => [['work_center' => 'ASSY', 'notes' => 'Pasang & setting timer']],
            'MAT-009' => [['work_center' => 'W1', 'notes' => 'Cutting & bending busbar tembaga']],
            'MAT-010' => [['work_center' => 'ASSY', 'notes' => 'Wiring kabel kontrol (NYAF)']],
            'MAT-011' => [['work_center' => 'ASSY', 'notes' => 'Wiring kabel daya (NYY)']],
            'MAT-012' => [['work_center' => 'ASSY', 'notes' => 'Pasang terminal block']],
            'MAT-013' => [['work_center' => 'ASSY', 'notes' => 'Pasang pilot lamp']],
            'MAT-014' => [['work_center' => 'ASSY', 'notes' => 'Pasang push button']],
            'MAT-015' => [['work_center' => 'ASSY', 'notes' => 'Pasang selector switch']],
            'MAT-016' => [['work_center' => 'ASSY', 'notes' => 'Pasang & kalibrasi panel meter']],
            'MAT-017' => [['work_center' => 'ASSY', 'notes' => 'Pasang cable gland']],
            'MAT-018' => [['work_center' => 'W1', 'notes' => 'Powder coating body panel']],
            'MAT-019' => [['work_center' => 'ASSY', 'notes' => 'Pasang baut & mur mounting komponen']],
            'MAT-020' => [['work_center' => 'ASSY', 'notes' => 'Wiring kabel grounding']],
            'MAT-021' => [['work_center' => 'PACKING', 'notes' => 'Tempel label nomenklatur sebelum packing']],
        ];

        $boms = [
            'FG-PNL-001' => [
                'name' => 'BOM Panel MDP',
                'materials' => [
                    'MAT-001' => 25, 'MAT-002' => 10, 'MAT-003' => 1,
                    'MAT-005' => 5, 'MAT-004' => 2, 'MAT-009' => 6,
                    'MAT-011' => 15, 'MAT-010' => 10, 'MAT-012' => 20,
                    'MAT-013' => 3, 'MAT-016' => 3, 'MAT-017' => 8,
                    'MAT-018' => 3, 'MAT-019' => 2, 'MAT-020' => 5,
                    'MAT-021' => 10,
                ],
            ],
            'FG-PNL-002' => [
                'name' => 'BOM Panel LVMDP',
                'materials' => [
                    'MAT-001' => 30, 'MAT-002' => 12, 'MAT-003' => 1,
                    'MAT-005' => 7, 'MAT-009' => 8, 'MAT-011' => 20,
                    'MAT-010' => 12, 'MAT-012' => 25, 'MAT-013' => 4,
                    'MAT-016' => 3, 'MAT-017' => 10, 'MAT-018' => 4,
                    'MAT-019' => 3, 'MAT-020' => 6, 'MAT-021' => 12,
                ],
            ],
            'FG-PNL-003' => [
                'name' => 'BOM Panel SDP',
                'materials' => [
                    'MAT-001' => 15, 'MAT-002' => 6, 'MAT-003' => 1,
                    'MAT-005' => 2, 'MAT-004' => 6, 'MAT-009' => 3,
                    'MAT-011' => 8, 'MAT-010' => 6, 'MAT-012' => 12,
                    'MAT-013' => 2, 'MAT-016' => 1, 'MAT-017' => 5,
                    'MAT-018' => 2, 'MAT-019' => 1, 'MAT-020' => 3,
                    'MAT-021' => 6,
                ],
            ],
            'FG-PNL-004' => [
                'name' => 'BOM Panel Distribusi Penerangan',
                'materials' => [
                    'MAT-002' => 8, 'MAT-003' => 1, 'MAT-004' => 12,
                    'MAT-010' => 8, 'MAT-012' => 15, 'MAT-013' => 2,
                    'MAT-015' => 1, 'MAT-017' => 4, 'MAT-018' => 1.5,
                    'MAT-019' => 1, 'MAT-020' => 2, 'MAT-021' => 6,
                ],
            ],
            'FG-PNL-005' => [
                'name' => 'BOM Panel Capacitor Bank',
                'materials' => [
                    'MAT-001' => 18, 'MAT-002' => 8, 'MAT-003' => 1,
                    'MAT-005' => 3, 'MAT-006' => 6, 'MAT-007' => 2,
                    'MAT-008' => 1, 'MAT-009' => 5, 'MAT-011' => 10,
                    'MAT-012' => 15, 'MAT-013' => 3, 'MAT-016' => 2,
                    'MAT-017' => 6, 'MAT-018' => 2.5, 'MAT-019' => 2,
                    'MAT-020' => 4, 'MAT-021' => 8,
                ],
            ],
            'FG-PNL-006' => [
                'name' => 'BOM Panel ATS',
                'materials' => [
                    'MAT-001' => 20, 'MAT-002' => 8, 'MAT-003' => 1,
                    'MAT-005' => 2, 'MAT-006' => 2, 'MAT-007' => 3,
                    'MAT-008' => 2, 'MAT-009' => 4, 'MAT-011' => 8,
                    'MAT-010' => 15, 'MAT-012' => 20, 'MAT-013' => 4,
                    'MAT-015' => 2, 'MAT-016' => 2, 'MAT-017' => 6,
                    'MAT-018' => 2.5, 'MAT-019' => 2, 'MAT-020' => 4,
                    'MAT-021' => 10,
                ],
            ],
            'FG-PNL-007' => [
                'name' => 'BOM Panel AMF',
                'materials' => [
                    'MAT-001' => 20, 'MAT-002' => 8, 'MAT-003' => 1,
                    'MAT-005' => 2, 'MAT-006' => 2, 'MAT-007' => 4,
                    'MAT-008' => 3, 'MAT-009' => 4, 'MAT-010' => 18,
                    'MAT-011' => 8, 'MAT-012' => 22, 'MAT-013' => 5,
                    'MAT-015' => 1, 'MAT-016' => 2, 'MAT-017' => 6,
                    'MAT-018' => 2.5, 'MAT-019' => 2, 'MAT-020' => 4,
                    'MAT-021' => 10,
                ],
            ],
            'FG-PNL-008' => [
                'name' => 'BOM Panel MCC',
                'materials' => [
                    'MAT-001' => 28, 'MAT-002' => 12, 'MAT-003' => 1,
                    'MAT-005' => 4, 'MAT-004' => 4, 'MAT-006' => 8,
                    'MAT-007' => 8, 'MAT-008' => 2, 'MAT-009' => 6,
                    'MAT-011' => 15, 'MAT-010' => 20, 'MAT-012' => 30,
                    'MAT-013' => 8, 'MAT-014' => 8, 'MAT-015' => 4,
                    'MAT-016' => 3, 'MAT-017' => 12, 'MAT-018' => 3.5,
                    'MAT-019' => 3, 'MAT-020' => 5, 'MAT-021' => 15,
                ],
            ],
            'FG-PNL-009' => [
                'name' => 'BOM Panel Meter (kWh)',
                'materials' => [
                    'MAT-002' => 6, 'MAT-003' => 1, 'MAT-004' => 3,
                    'MAT-009' => 2, 'MAT-011' => 4, 'MAT-010' => 4,
                    'MAT-012' => 8, 'MAT-013' => 1, 'MAT-016' => 4,
                    'MAT-017' => 3, 'MAT-018' => 1, 'MAT-019' => 1,
                    'MAT-020' => 2, 'MAT-021' => 4,
                ],
            ],
            'FG-PNL-010' => [
                'name' => 'BOM Panel Genset',
                'materials' => [
                    'MAT-001' => 18, 'MAT-002' => 8, 'MAT-003' => 1,
                    'MAT-005' => 2, 'MAT-006' => 2, 'MAT-007' => 5,
                    'MAT-008' => 2, 'MAT-009' => 4, 'MAT-010' => 15,
                    'MAT-011' => 6, 'MAT-012' => 18, 'MAT-013' => 6,
                    'MAT-015' => 2, 'MAT-016' => 3, 'MAT-017' => 6,
                    'MAT-018' => 2.5, 'MAT-019' => 2, 'MAT-020' => 4,
                    'MAT-021' => 8,
                ],
            ],
        ];

        DB::transaction(function () use ($parts, $workCenterIds, $routingOperations, $materialOperations, $boms): void {
            foreach ($boms as $partNumber => $data) {
                /** @var Part|null $part */
                $part = $parts[$partNumber] ?? null;

                if (! $part) {
                    continue;
                }

                $bom = Bom::updateOrCreate(
                    ['part_id' => $part->id],
                    [
                        'name' => $data['name'],
                        'description' => $data['name'].' (dibuat otomatis oleh seeder)',
                        'is_active' => true,
                        'planning_strategy' => Bom::PLANNING_STRATEGY_ORDER_ORIENTED,
                    ]
                );

                $bom->items()->delete();

                $sortOrder = 0;
                $routingHostItem = null;

                foreach ($data['materials'] as $materialPartNumber => $quantity) {
                    /** @var Part|null $material */
                    $material = $parts[$materialPartNumber] ?? null;

                    if (! $material) {
                        continue;
                    }

                    $materialItem = BomItem::create([
                        'bom_id' => $bom->id,
                        'line_type' => 'part',
                        'component_part_id' => $material->id,
                        'uom_id' => $material->default_uom_id,
                        'quantity' => $quantity,
                        'sort_order' => $sortOrder++,
                    ]);

                    if ($materialPartNumber === 'MAT-003') {
                        $routingHostItem = $materialItem;
                    }

                    // A material can't exist without at least one process of its own.
                    foreach ($materialOperations[$materialPartNumber] ?? [] as $k => $operation) {
                        $workCenterId = $workCenterIds[$operation['work_center']] ?? null;

                        if (! $workCenterId) {
                            continue;
                        }

                        BomItem::create([
                            'bom_id' => $bom->id,
                            'parent_bom_item_id' => $materialItem->id,
                            'line_type' => 'operation',
                            'work_center_id' => $workCenterId,
                            'notes' => $operation['notes'],
                            'sort_order' => $k,
                        ]);
                    }
                }

                // Beyond its own process above, the enclosure (MAT-003) also hosts the
                // full finishing routing - the steps that complete the whole panel, not
                // just that one material.
                if ($routingHostItem) {
                    foreach ($routingOperations as $j => $operation) {
                        $workCenterId = $workCenterIds[$operation['work_center']] ?? null;

                        if (! $workCenterId) {
                            continue;
                        }

                        BomItem::create([
                            'bom_id' => $bom->id,
                            'parent_bom_item_id' => $routingHostItem->id,
                            'line_type' => 'operation',
                            'work_center_id' => $workCenterId,
                            'notes' => $operation['notes'],
                            'sort_order' => $j,
                        ]);
                    }
                }
            }
        });
    }
}
