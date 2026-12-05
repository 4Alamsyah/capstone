<?php

use App\Models\AppSetting;
use App\Models\ChartOfAccount;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\FiscalPeriod;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\User;

function pphFixture(): array
{
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $customer = Customer::query()->create(['name' => 'PT Pemotong']);

    Currency::query()->firstOrCreate(['code' => 'IDR'], ['name' => 'Rupiah', 'is_active' => true]);

    FiscalPeriod::query()->create([
        'code' => 'FY-TEST',
        'start_date' => now()->startOfYear()->toDateString(),
        'end_date' => now()->endOfYear()->toDateString(),
        'status' => 'open',
    ]);

    $ids = [];
    foreach ([
        'gl_ar_account_id' => ['1100', 'AR', 'asset'],
        'gl_sales_revenue_account_id' => ['4100', 'Revenue', 'revenue'],
        'gl_sales_tax_payable_account_id' => ['2100', 'PPN Payable', 'liability'],
        'gl_pph_prepaid_account_id' => ['1300', 'PPh Prepaid', 'asset'],
        'gl_cash_bank_account_id' => ['1000', 'Cash', 'asset'],
    ] as $key => [$code, $name, $type]) {
        $account = ChartOfAccount::query()->create(['code' => $code, 'name' => $name, 'category' => $type, 'account_type' => $type, 'status' => 'active']);
        AppSetting::set($key, (string) $account->id);
        $ids[$key] = $account->id;
    }

    AppSetting::set('tax_rate', '10');
    AppSetting::set('pph23_rate', '2');
    AppSetting::set('pph_final_rate', '1.7');

    return [$user, $customer, $ids];
}

function invoicePayload(Customer $customer, ?string $pphType): array
{
    return [
        'customer_id' => $customer->id,
        'invoice_date' => now()->toDateString(),
        'currency_code' => 'IDR',
        'pph_type' => $pphType,
        'lines' => [['description' => 'Jasa instalasi', 'quantity' => 1, 'unit_price' => 1000000]],
    ];
}

test('pph 23 is computed on the subtotal before vat and stored as a snapshot', function () {
    [$user, $customer] = pphFixture();

    $this->actingAs($user)->post(route('sales.invoices.store'), invoicePayload($customer, 'pph23'))->assertRedirect();

    $invoice = Invoice::query()->firstOrFail();
    expect((float) $invoice->subtotal)->toBe(1000000.0)
        ->and((float) $invoice->tax_amount)->toBe(100000.0)
        ->and((float) $invoice->total_amount)->toBe(1100000.0)
        ->and($invoice->pph_type)->toBe('pph23')
        ->and((float) $invoice->pph_rate)->toBe(2.0)
        ->and((float) $invoice->pph_amount)->toBe(20000.0)
        ->and($invoice->netAmount())->toBe(1080000.0);

    // Changing the configured rate must not touch the saved invoice.
    AppSetting::set('pph23_rate', '5');
    expect((float) $invoice->fresh()->pph_amount)->toBe(20000.0);
});

test('pph final uses its own configurable rate and no pph leaves totals untouched', function () {
    [$user, $customer] = pphFixture();

    $this->actingAs($user)->post(route('sales.invoices.store'), invoicePayload($customer, 'pph_final'))->assertRedirect();
    $this->actingAs($user)->post(route('sales.invoices.store'), invoicePayload($customer, null))->assertRedirect();

    [$withPph, $withoutPph] = Invoice::query()->orderBy('id')->get()->all();

    expect((float) $withPph->pph_amount)->toBe(17000.0)
        ->and((float) $withoutPph->pph_amount)->toBe(0.0)
        ->and($withoutPph->pph_type)->toBeNull()
        ->and($withoutPph->netAmount())->toBe(1100000.0);
});

test('unknown pph type is rejected', function () {
    [$user, $customer] = pphFixture();

    $this->actingAs($user)->post(route('sales.invoices.store'), invoicePayload($customer, 'pph21'))
        ->assertSessionHasErrors('pph_type');
});

test('posting a pph invoice books net AR plus prepaid pph and balances', function () {
    [$user, $customer, $ids] = pphFixture();

    $this->actingAs($user)->post(route('sales.invoices.store'), invoicePayload($customer, 'pph23'));
    $invoice = Invoice::query()->firstOrFail();

    $this->actingAs($user)->post(route('sales.invoices.send', $invoice))->assertSessionHas('success');

    $lines = JournalEntry::query()->firstOrFail()->lines;
    $sum = fn (string $type, ?int $account = null) => (float) $lines
        ->where('line_type', $type)
        ->when($account, fn ($c) => $c->where('chart_of_account_id', $account))
        ->sum('amount');

    expect($sum('debit', $ids['gl_ar_account_id']))->toBe(1080000.0)
        ->and($sum('debit', $ids['gl_pph_prepaid_account_id']))->toBe(20000.0)
        ->and($sum('credit', $ids['gl_sales_revenue_account_id']))->toBe(1000000.0)
        ->and($sum('credit', $ids['gl_sales_tax_payable_account_id']))->toBe(100000.0)
        ->and($sum('debit'))->toBe($sum('credit'));
});

test('posting fails with a clear message when the pph prepaid account is not mapped', function () {
    [$user, $customer] = pphFixture();
    AppSetting::set('gl_pph_prepaid_account_id', '');

    $this->actingAs($user)->post(route('sales.invoices.store'), invoicePayload($customer, 'pph23'));
    $invoice = Invoice::query()->firstOrFail();

    $this->actingAs($user)->post(route('sales.invoices.send', $invoice))->assertSessionHasErrors('invoice');

    expect($invoice->fresh()->status)->toBe(Invoice::STATUS_DRAFT);
    $this->assertDatabaseCount('journal_entries', 0);
});

test('payment is capped at the net amount and settles the invoice in full', function () {
    [$user, $customer] = pphFixture();

    $this->actingAs($user)->post(route('sales.invoices.store'), invoicePayload($customer, 'pph23'));
    $invoice = Invoice::query()->firstOrFail();
    $this->actingAs($user)->post(route('sales.invoices.send', $invoice));
    $invoice->update(['payment_approval_status' => Invoice::PAYMENT_APPROVAL_APPROVED]);

    $payment = ['payment_date' => now()->toDateString(), 'payment_method' => 'bank_transfer'];

    // The gross total (1,100,000) is more than the customer will ever pay.
    $this->actingAs($user)->post(route('sales.invoices.record-payment.store', $invoice), $payment + ['amount' => 1100000])
        ->assertSessionHasErrors('amount');

    $this->actingAs($user)->post(route('sales.invoices.record-payment.store', $invoice), $payment + ['amount' => 1080000])
        ->assertSessionHas('success');

    expect($invoice->fresh()->status)->toBe(Invoice::STATUS_PAID);
});
