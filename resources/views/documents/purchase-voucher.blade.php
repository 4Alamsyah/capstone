
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payment Voucher</title>

    <style>
        @page {
            margin: 25mm;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #000;
        }

        .voucher {
            width: 100%;
            border: 1px solid #000;
            padding: 12px;
            box-sizing: border-box;
        }

        .title {
            text-align: center;
            font-size: 16px;
            font-weight: bold;
            margin: 5px 0 20px;
        }

        .details {
            width: 100%;
            border-collapse: collapse;
        }

        .details td {
            padding: 5px 2px;
            vertical-align: top;
        }

        .field-label {
            width: 85px;
            font-weight: bold;
        }

        .separator {
            width: 10px;
        }

        .field-value {
            border-bottom: 1px solid #000;
            overflow-wrap: break-word;
        }

        .date-label {
            width: 35px;
            padding-left: 10px;
        }

        .date-value {
            width: 85px;
            border-bottom: 1px solid #000;
        }

        .signature-table {
            width: 80%;
            margin: 25px auto 5px;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .signature-header {
            border: 1px solid #000;
            text-align: center;
            padding: 5px;
            font-weight: bold;
        }

        .signature-space {
            border-left: 1px solid #000;
            border-right: 1px solid #000;
            height: 65px;
        }

        .signature-name {
            border: 1px solid #000;
            text-align: center;
            padding: 5px;
        }

        .signature-gap {
            width: 35px;
        }
    </style>
</head>

<body>
    <div class="voucher">

        <div class="title">
            PAYMENT VOUCHER
        </div>

        <table class="details">
            <tr>
                <td class="field-label">KODE PROJ</td>
                <td class="separator">:</td>
                <td class="field-value">
                    {{ $purchaseVoucher->project_code
                        ?? $purchaseVoucher->customerOrder?->project_code
                        ?? '' }}
                </td>
                <td class="date-label">DATE</td>
                <td class="separator">:</td>
                <td class="date-value">
                    {{ $purchaseVoucher->approved_at?->format('d/m/Y') }}
                </td>
            </tr>

            <tr>
                <td class="field-label">SUMMARY</td>
                <td class="separator">:</td>
                <td class="field-value" colspan="4">
                    {{ $purchaseVoucher->notes ?? '' }}
                </td>
            </tr>

            <tr>
                <td class="field-label">PAID TO</td>
                <td class="separator">:</td>
                <td class="field-value" colspan="4">
                    {{ $purchaseVoucher->paid_to ?? '' }}
                </td>
            </tr>

            <tr>
                <td colspan="6" style="height: 12px;"></td>
            </tr>

            <tr>
                <td class="field-label">ACCOUNT</td>
                <td class="separator">:</td>
                <td class="field-value" colspan="4">
                    @if ($purchaseVoucher->chartOfAccount)
                        {{ $purchaseVoucher->chartOfAccount->code }}
                        -
                        {{ $purchaseVoucher->chartOfAccount->name }}
                    @endif
                </td>
            </tr>
        </table>

        <table class="signature-table">
            <tr>
                <td class="signature-header">PREPARED BY</td>
                <td class="signature-gap"></td>
                <td class="signature-header">APPROVE BY</td>
            </tr>

            <tr>
                <td class="signature-space"></td>
                <td></td>
                <td class="signature-space"></td>
            </tr>

            <tr>
                <td class="signature-name">
                    {{ $purchaseVoucher->creator?->name ?? '' }}
                </td>
                <td></td>
                <td class="signature-name">
                    {{ $purchaseVoucher->approver?->name ?? '' }}
                </td>
            </tr>
        </table>

    </div>
</body>
</html>
