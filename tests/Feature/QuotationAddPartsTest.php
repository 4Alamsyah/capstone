<?php

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\CustomerOrderItem;
use App\Models\Part;
use App\Models\PurchaseVoucher;
use App\Models\User;
use App\Models\WorkOrder;

function makeConvertedOrder(int $status): array
{
    $customer = Customer::query()->create(['name' => 'PT Add Parts', 'currency_code' => 'IDR']);

    $existing = Part::query()->create([
        'part_number' => 'EXIST-001', 'name' => 'Existing', 'selling_price' => 1000, 'inventory_type' => 'material',
    ]);

    $order = CustomerOrder::query()->create([
        'co_number' => 'CO-TEST-00001',
        'quotation_number' => 'QT-TEST-00001',
        'customer_id' => $customer->id,
        'status' => $status,
        'order_date' => now()->toDateString(),
        'currency_code' => 'IDR',
        'subtotal' => 2000,
        'needs_mo_suggestion' => false,
    ]);

    CustomerOrderItem::query()->create([
        'customer_order_id' => $order->id, 'part_id' => $existing->id, 'quantity' => 2, 'unit' => 'PCS',
        'unit_price' => 1000, 'line_total' => 2000, 'stock_on_hand' => 0, 'requires_mo' => false,
    ]);

    return [$order, $existing];
}

function adminUser(): User
{
    return User::factory()->create(['role' => User::ROLE_ADMIN]);
}

test('parts can be added to a registered order without touching existing lines', function () {
    [$order, $existing] = makeConvertedOrder(CustomerOrder::STATUS_REGISTERED);
    $newPart = Part::query()->create(['part_number' => 'NEW-001', 'name' => 'New', 'selling_price' => 500, 'inventory_type' => 'material']);
    $existingItemId = $order->items()->first()->id;

    $this->actingAs(adminUser())
        ->post(route('sales.quotations.add-parts', $order), [
            'lines' => [['part_id' => $newPart->id, 'quantity' => 3, 'unit_price' => 500]],
        ])
        ->assertRedirect(route('sales.quotations.index'));

    $order->refresh();
    expect($order->items()->count())->toBe(2);
    expect($order->items()->where('id', $existingItemId)->exists())->toBeTrue();
    expect((float) $order->subtotal)->toBe(3500.0);
    expect(WorkOrder::query()->count())->toBe(0);
});

test('adding a part to a confirmed order creates its work order and purchase voucher', function () {
    [$order] = makeConvertedOrder(CustomerOrder::STATUS_CONFIRMED);

    $newPart = Part::query()->create(['part_number' => 'MFG-001', 'name' => 'Made', 'selling_price' => 500, 'inventory_type' => 'material']);
    $material = Part::query()->create(['part_number' => 'MAT-001', 'name' => 'Raw', 'selling_price' => 10, 'inventory_type' => 'material']);
    $bom = Bom::query()->create(['part_id' => $newPart->id, 'name' => 'BOM MFG', 'is_active' => true]);
    BomItem::query()->create(['bom_id' => $bom->id, 'line_type' => 'part', 'component_part_id' => $material->id, 'quantity' => 2, 'sort_order' => 1]);

    $this->actingAs(adminUser())
        ->post(route('sales.quotations.add-parts', $order), [
            'lines' => [['part_id' => $newPart->id, 'quantity' => 3, 'unit_price' => 500]],
        ])
        ->assertRedirect(route('sales.quotations.index'));

    $wo = WorkOrder::query()->first();
    expect($wo)->not->toBeNull();
    expect($wo->bom_id)->toBe($bom->id);
    expect((float) $wo->quantity)->toBe(3.0);

    $pv = PurchaseVoucher::query()->where('customer_order_id', $order->id)->first();
    expect($pv)->not->toBeNull();
    expect((float) $pv->items()->first()->quantity)->toBe(6.0);
});

test('adding a part without active bom to a confirmed order is rejected', function () {
    [$order] = makeConvertedOrder(CustomerOrder::STATUS_CONFIRMED);
    $newPart = Part::query()->create(['part_number' => 'NOBOM-001', 'name' => 'No BOM', 'selling_price' => 500, 'inventory_type' => 'material']);

    $this->actingAs(adminUser())
        ->post(route('sales.quotations.add-parts', $order), [
            'lines' => [['part_id' => $newPart->id, 'quantity' => 1, 'unit_price' => 500]],
        ])
        ->assertSessionHasErrors('lines');

    expect($order->items()->count())->toBe(1);
    expect(WorkOrder::query()->count())->toBe(0);
});

test('parts cannot be added once the order is picking', function () {
    [$order] = makeConvertedOrder(CustomerOrder::STATUS_PICKING);
    $newPart = Part::query()->create(['part_number' => 'LATE-001', 'name' => 'Late', 'selling_price' => 500, 'inventory_type' => 'material']);

    $this->actingAs(adminUser())
        ->post(route('sales.quotations.add-parts', $order), [
            'lines' => [['part_id' => $newPart->id, 'quantity' => 1, 'unit_price' => 500]],
        ])
        ->assertSessionHas('error');

    expect($order->items()->count())->toBe(1);
});
