<?php

namespace App\Http\Controllers;

use App\Models\ApInvoice;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printable cash vouchers matching the company's MASTER PAYMENT VOUCHER
 * (money paid to a supplier) and INCOME VOUCHER (money received from a customer)
 * templates. Each is generated from an already-recorded payment.
 */
class PaymentVoucherController extends Controller
{
    public function payment(Payment $payment): Response
    {
        abort_unless($payment->payable_type === ApInvoice::class, 404);

        $payment->loadMissing(['payable.supplier', 'payable.purchaseOrder', 'recordedBy']);
        /** @var ApInvoice $apInvoice */
        $apInvoice = $payment->payable;

        return $this->render('payment', $payment, [
            'projectCode' => $apInvoice->purchaseOrder?->project_code,
            'summary' => sprintf(
                'Pembayaran AP Invoice %s%s - %s %s',
                $apInvoice->ap_invoice_number,
                $apInvoice->supplier_invoice_number ? ' (Inv. supplier '.$apInvoice->supplier_invoice_number.')' : '',
                $apInvoice->currency_code,
                number_format((float) $payment->amount, 2, '.', ','),
            ),
            'party' => $apInvoice->supplier?->name,
            'account' => trim((Payment::methodLabels()[$payment->payment_method] ?? $payment->payment_method)
                .($payment->reference_number ? ' - '.$payment->reference_number : '')),
            'approvedBy' => $apInvoice->approved_by ? User::find($apInvoice->approved_by)?->name : null,
        ]);
    }

    public function income(Payment $payment): Response
    {
        abort_unless($payment->payable_type === Invoice::class, 404);

        $payment->loadMissing(['payable.customer', 'payable.customerOrder', 'recordedBy']);
        /** @var Invoice $invoice */
        $invoice = $payment->payable;

        return $this->render('income', $payment, [
            'projectCode' => $invoice->customerOrder?->project_code,
            'summary' => sprintf(
                'Pelunasan Invoice %s - %s %s',
                $invoice->invoice_number,
                $invoice->currency_code,
                number_format((float) $payment->amount, 2, '.', ','),
            ),
            'party' => $invoice->customer?->company_name ?: $invoice->customer?->name,
            'docNo' => $invoice->invoice_number,
            'description' => trim(implode(' - ', array_filter([
                Payment::methodLabels()[$payment->payment_method] ?? $payment->payment_method,
                $payment->reference_number,
                $payment->notes,
            ]))),
            'approvedBy' => $invoice->payment_approved_by ? User::find($invoice->payment_approved_by)?->name : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(string $kind, Payment $payment, array $data): Response
    {
        $pdf = Pdf::loadView('documents.cash-voucher', $data + [
            'kind' => $kind,
            'payment' => $payment,
            'preparedBy' => $payment->recordedBy?->name,
            'logoDataUri' => $this->companyLogoDataUri(),
        ])->setPaper('a4', 'landscape');

        $prefix = $kind === 'payment' ? 'PaymentVoucher' : 'IncomeVoucher';

        return $pdf->stream($prefix.'-'.$payment->payment_number.'.pdf');
    }

    private function companyLogoDataUri(): ?string
    {
        $path = public_path('denki.png');

        if (! is_file($path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode((string) file_get_contents($path));
    }
}
