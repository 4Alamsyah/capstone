<?php

namespace Database\Seeders;

use App\Models\WorkCenter;
use Illuminate\Database\Seeder;

class WorkCenterSeeder extends Seeder
{
    /**
     * Seeds the standard fabrication routing stations used by BOM operations
     * (e.g. PanelBomSeeder's Cutting/Assembly/Inspection/Packing routing).
     */
    public function run(): void
    {
        $workCenters = [
            ['name' => 'W1', 'description' => 'Cutting & fabrikasi body panel (cutting plat, punching, bending)', 'employee_count' => 2],
            ['name' => 'ASSY', 'description' => 'Perakitan komponen elektrikal & wiring panel', 'employee_count' => 3],
            ['name' => 'FINAL INSPECTION', 'description' => 'Uji fungsi & QC sebelum panel dikirim', 'employee_count' => 1],
            ['name' => 'PACKING', 'description' => 'Packing & persiapan pengiriman', 'employee_count' => 1],
        ];

        foreach ($workCenters as $workCenter) {
            WorkCenter::updateOrCreate(
                ['name' => $workCenter['name']],
                [
                    'description' => $workCenter['description'],
                    'employee_count' => $workCenter['employee_count'],
                ]
            );
        }
    }
}
