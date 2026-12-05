<?php

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseVoucher;
use App\Models\PurchaseVoucherItem;

function poWithVoucherNotes(?string $poNotes, array $voucherNotes): PurchaseOrder
{
    $po = new PurchaseOrder(['approval_notes' => $poNotes]);
    $items = collect();

    foreach ($voucherNotes as $notes) {
        $voucherItem = new PurchaseVoucherItem();
        $voucherItem->setRelation('purchaseVoucher', new PurchaseVoucher(['approval_notes' => $notes]));

        $item = new PurchaseOrderItem();
        $item->setRelation('purchaseVoucherItem', $voucherItem);
        $items->push($item);
    }

    return $po->setRelation('items', $items);
}

test('po comment uses its own approval notes first', function () {
    expect(poWithVoucherNotes('PO ok', ['PV ok'])->commentText())->toBe('PO ok');
});

test('po comment falls back to the voucher approval notes, de-duplicated', function () {
    expect(poWithVoucherNotes(null, ['Disetujui BOD', 'Disetujui BOD', null])->commentText())->toBe('Disetujui BOD');
    expect(poWithVoucherNotes('  ', ['A', 'B'])->commentText())->toBe("A\nB");
});

test('po comment is empty when neither side has notes', function () {
    expect(poWithVoucherNotes(null, [null])->commentText())->toBe('');
});
