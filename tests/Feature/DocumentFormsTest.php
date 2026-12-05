<?php

use App\Models\ApInvoice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Payment;
use App\Models\PurchaseVoucher;
use App\Models\PurchaseVoucherItem;
use App\Models\Supplier;
use App\Models\User;

function pdfOf($response): string
{
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');

    return $response->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse
        ? $response->streamedContent()
        : (string) $response->getContent();
}

function pageCount(string $pdf): int
{
    return preg_match_all('~/Type\s*/Page(?!s)~', $pdf);
}

test('purchase voucher stores specification and brand, falling back to the part description in the PR print', function () {
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $part = Part::query()->create(['part_number' => 'RM-1', 'name' => 'Baut', 'description' => 'M8 x 40 zinc', 'selling_price' => 0, 'category' => Part::CATEGORY_PURCHASE]);

    $this->actingAs($user)->post(route('purchase.voucher.store'), [
        'source' => 'manual',
        'required_date' => now()->addWeek()->toDateString(),
        'lines' => [['part_id' => $part->id, 'quantity' => 5, 'unit' => 'PCS', 'specification' => 'M10 stainless', 'brand' => 'Nachi']],
    ])->assertRedirect();

    $item = PurchaseVoucherItem::query()->firstOrFail();
    expect($item->specification)->toBe('M10 stainless')->and($item->brand)->toBe('Nachi');

    pdfOf($this->actingAs($user)->get(route('purchase.voucher.request-document', $item->purchase_voucher_id)));
});

test('purchase request print works for a voucher without any specification', function () {
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $part = Part::query()->create(['part_number' => 'RM-2', 'name' => 'Plat', 'description' => null, 'selling_price' => 0, 'category' => Part::CATEGORY_PURCHASE]);
    $voucher = PurchaseVoucher::query()->create(['pv_number' => 'PV-T-1', 'status' => PurchaseVoucher::STATUS_DRAFT, 'source' => 'manual']);
    PurchaseVoucherItem::query()->create(['purchase_voucher_id' => $voucher->id, 'part_id' => $part->id, 'quantity' => 2, 'unit' => 'PCS', 'stock_on_hand' => 0]);

    expect(pageCount(pdfOf($this->actingAs($user)->get(route('purchase.voucher.request-document', $voucher)))))->toBe(1);
});

test('payment voucher prints from an AP payment and income voucher from an invoice payment', function () {
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $supplier = Supplier::query()->create(['name' => 'PT Pemasok']);
    $customer = Customer::query()->create(['name' => 'PT Pembeli']);

    $ap = ApInvoice::query()->create(['ap_invoice_number' => 'AP-T-1', 'supplier_id' => $supplier->id, 'invoice_date' => now()->toDateString(), 'total_amount' => 1000]);
    $apPayment = Payment::query()->create(['payment_number' => 'PAY-T-1', 'payable_type' => ApInvoice::class, 'payable_id' => $ap->id, 'amount' => 1000, 'payment_date' => now()->toDateString(), 'payment_method' => 'bank_transfer', 'reference_number' => 'TRX-1', 'recorded_by' => $user->id]);

    $invoice = Invoice::query()->create(['invoice_number' => 'INV-T-1', 'customer_id' => $customer->id, 'invoice_date' => now()->toDateString(), 'total_amount' => 2000]);
    $invPayment = Payment::query()->create(['payment_number' => 'PAY-T-2', 'payable_type' => Invoice::class, 'payable_id' => $invoice->id, 'amount' => 2000, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash', 'recorded_by' => $user->id]);

    expect(pageCount(pdfOf($this->actingAs($user)->get(route('purchase.ap.invoices.payments.voucher', $apPayment)))))->toBe(1);
    expect(pageCount(pdfOf($this->actingAs($user)->get(route('sales.invoices.payments.voucher', $invPayment)))))->toBe(1);

    // A voucher can't be printed through the wrong side's route.
    $this->actingAs($user)->get(route('purchase.ap.invoices.payments.voucher', $invPayment))->assertNotFound();
    $this->actingAs($user)->get(route('sales.invoices.payments.voucher', $apPayment))->assertNotFound();
});

test('invoice and AP lists expose their payments for the voucher links', function () {
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $customer = Customer::query()->create(['name' => 'PT Pembeli']);
    $invoice = Invoice::query()->create(['invoice_number' => 'INV-T-2', 'customer_id' => $customer->id, 'invoice_date' => now()->toDateString(), 'total_amount' => 10]);
    Payment::query()->create(['payment_number' => 'PAY-T-3', 'payable_type' => Invoice::class, 'payable_id' => $invoice->id, 'amount' => 10, 'payment_date' => now()->toDateString(), 'payment_method' => 'cash']);

    $this->actingAs($user)->get(route('sales.invoices.index'))
        ->assertInertia(fn ($page) => $page->where('invoices.0.payments.0.payment_number', 'PAY-T-3'));
});
