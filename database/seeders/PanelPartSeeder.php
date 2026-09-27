<?php

namespace Database\Seeders;

use App\Models\Part;
use App\Models\Uom;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

class PanelPartSeeder extends Seeder
{
    /**
     * Seeds 10 finished-goods panel parts plus the raw materials used to
     * fabricate them (steel enclosures, breakers, busbar, cable, hardware, ...).
     */
    public function run(): void
    {
        $uomIdByCode = Uom::pluck('id', 'code');
        $warehouseId = Warehouse::where('code', 'MAIN')->value('id');

        $panels = [
            ['part_number' => 'FG-PNL-001', 'name' => 'Panel MDP (Main Distribution Panel)', 'selling_price' => 35000000],
            ['part_number' => 'FG-PNL-002', 'name' => 'Panel LVMDP (Low Voltage Main Distribution Panel)', 'selling_price' => 45000000],
            ['part_number' => 'FG-PNL-003', 'name' => 'Panel SDP (Sub Distribution Panel)', 'selling_price' => 20000000],
            ['part_number' => 'FG-PNL-004', 'name' => 'Panel Distribusi Penerangan (Lighting Panel)', 'selling_price' => 12000000],
            ['part_number' => 'FG-PNL-005', 'name' => 'Panel Capacitor Bank', 'selling_price' => 28000000],
            ['part_number' => 'FG-PNL-006', 'name' => 'Panel ATS (Automatic Transfer Switch)', 'selling_price' => 32000000],
            ['part_number' => 'FG-PNL-007', 'name' => 'Panel AMF (Automatic Mains Failure)', 'selling_price' => 30000000],
            ['part_number' => 'FG-PNL-008', 'name' => 'Panel MCC (Motor Control Center)', 'selling_price' => 38000000],
            ['part_number' => 'FG-PNL-009', 'name' => 'Panel Meter (kWh Metering Panel)', 'selling_price' => 15000000],
            ['part_number' => 'FG-PNL-010', 'name' => 'Panel Genset (Generator Control Panel)', 'selling_price' => 25000000],
        ];

        foreach ($panels as $panel) {
            Part::updateOrCreate(
                ['part_number' => $panel['part_number']],
                [
                    'name' => $panel['name'],
                    'category' => Part::CATEGORY_MANUFACTURE,
                    'inventory_type' => Part::INVENTORY_TYPE_MATERIAL,
                    'default_uom_id' => $uomIdByCode['PCS'] ?? null,
                    'default_warehouse_id' => $warehouseId,
                    'selling_price' => $panel['selling_price'],
                    'safety_stock' => 2,
                ]
            );
        }

        $materials = [
            ['part_number' => 'MAT-001', 'name' => 'Plat Besi 2mm', 'uom' => 'KG'],
            ['part_number' => 'MAT-002', 'name' => 'Plat Besi 1.2mm', 'uom' => 'KG'],
            ['part_number' => 'MAT-003', 'name' => 'Box Panel / Enclosure Custom', 'uom' => 'PCS'],
            ['part_number' => 'MAT-004', 'name' => 'MCB 1 Phase', 'uom' => 'PCS'],
            ['part_number' => 'MAT-005', 'name' => 'MCCB 3 Phase', 'uom' => 'PCS'],
            ['part_number' => 'MAT-006', 'name' => 'Kontaktor (Magnetic Contactor)', 'uom' => 'PCS'],
            ['part_number' => 'MAT-007', 'name' => 'Relay Kontrol', 'uom' => 'PCS'],
            ['part_number' => 'MAT-008', 'name' => 'Timer / Time Delay Relay', 'uom' => 'PCS'],
            ['part_number' => 'MAT-009', 'name' => 'Busbar Tembaga', 'uom' => 'METER'],
            ['part_number' => 'MAT-010', 'name' => 'Kabel NYAF (Control Cable)', 'uom' => 'METER'],
            ['part_number' => 'MAT-011', 'name' => 'Kabel NYY (Power Cable)', 'uom' => 'METER'],
            ['part_number' => 'MAT-012', 'name' => 'Terminal Block', 'uom' => 'PCS'],
            ['part_number' => 'MAT-013', 'name' => 'Pilot Lamp / Lampu Indikator', 'uom' => 'PCS'],
            ['part_number' => 'MAT-014', 'name' => 'Push Button', 'uom' => 'PCS'],
            ['part_number' => 'MAT-015', 'name' => 'Selector Switch', 'uom' => 'PCS'],
            ['part_number' => 'MAT-016', 'name' => 'Panel Meter (Ampere/Volt)', 'uom' => 'PCS'],
            ['part_number' => 'MAT-017', 'name' => 'Cable Gland', 'uom' => 'PCS'],
            ['part_number' => 'MAT-018', 'name' => 'Cat Powder Coating', 'uom' => 'KG'],
            ['part_number' => 'MAT-019', 'name' => 'Baut & Mur Panel (Bolt & Nut Set)', 'uom' => 'BOX'],
            ['part_number' => 'MAT-020', 'name' => 'Kabel Grounding', 'uom' => 'METER'],
            ['part_number' => 'MAT-021', 'name' => 'Label Nomenklatur Panel (Nameplate)', 'uom' => 'PCS'],
        ];

        foreach ($materials as $material) {
            Part::updateOrCreate(
                ['part_number' => $material['part_number']],
                [
                    'name' => $material['name'],
                    'category' => Part::CATEGORY_PURCHASE,
                    'inventory_type' => Part::INVENTORY_TYPE_MATERIAL,
                    'default_uom_id' => $uomIdByCode[$material['uom']] ?? null,
                    'default_warehouse_id' => $warehouseId,
                    'selling_price' => 0,
                    'safety_stock' => 0,
                ]
            );
        }
    }
}
