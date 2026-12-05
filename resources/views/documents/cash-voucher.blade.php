<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $kind === 'payment' ? 'Payment Voucher' : 'Income Voucher' }} {{ $payment->payment_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #111; font-size: 11px; line-height: 1.35; }
        table { border-collapse: collapse; width: 100%; }
        @page { size: A4 landscape; margin: 10mm; }

        .copies > tbody > tr > td { width: 50%; vertical-align: top; }
        .copies > tbody > tr > td:first-child { padding-right: 8px; }
        .copies > tbody > tr > td:last-child { padding-left: 8px; }

        .voucher { border: 1px solid #111; padding: 8px; }
        .head td { vertical-align: middle; }
        .head img { width: 36px; height: 36px; }
        .title { text-align: center; font-size: 16px; font-weight: 700; letter-spacing: 1px; }
        .number { text-align: center; font-size: 10px; margin-bottom: 6px; }

        .fields td { border: 1px solid #111; padding: 4px 6px; }
        .fields .label { width: 28%; font-weight: 700; background: #efefef; }
        .fields .tall { height: 42px; vertical-align: top; }

        .types td { border: 1px solid #111; padding: 4px 6px; text-align: center; font-weight: 700; }
        .box { display: inline-block; width: 12px; height: 12px; border: 1px solid #111; text-align: center; line-height: 11px; font-size: 10px; margin-right: 4px; }

        .sign { margin-top: 8px; }
        .sign th { border: 1px solid #111; background: #efefef; padding: 4px; width: 50%; }
        .sign td { border: 1px solid #111; height: 70px; vertical-align: bottom; text-align: center; padding: 0 4px 4px; }
    </style>
</head>
<body>
@php
    $title = $kind === 'payment' ? 'PAYMENT VOUCHER' : 'INCOME VOUCHER';
@endphp
<table class="copies">
    <tbody>
    <tr>
        @foreach ([1, 2] as $copy)
            <td>
                <div class="voucher">
                    <table class="head">
                        <tr>
                            <td style="width: 40px;">@if ($logoDataUri)<img src="{{ $logoDataUri }}" alt="Logo">@endif</td>
                            <td class="title">{{ $title }}</td>
                            <td style="width: 40px;"></td>
                        </tr>
                    </table>
                    <div class="number">{{ $payment->payment_number }}</div>

                    <table class="fields">
                        <tr>
                            <td class="label">KODE PROJ</td>
                            <td>{{ $projectCode ?: '-' }}</td>
                            <td class="label" style="width: 16%;">DATE</td>
                            <td style="width: 22%;">{{ $payment->payment_date?->format('d/m/Y') }}</td>
                        </tr>
                    </table>

                    @if ($kind === 'income')
                        <table class="types" style="margin-top: 3px;">
                            <tr>
                                <td><span class="box">X</span>PAYMENT</td>
                                <td><span class="box"></span>LOAN</td>
                                <td><span class="box"></span>RETURN</td>
                            </tr>
                        </table>
                    @endif

                    <table class="fields" style="margin-top: 3px;">
                        <tr>
                            <td class="label tall">SUMMARY</td>
                            <td class="tall">{{ $summary }}</td>
                        </tr>
                        @if ($kind === 'payment')
                            <tr>
                                <td class="label">PAID TO</td>
                                <td>{{ $party ?: '-' }}</td>
                            </tr>
                            <tr>
                                <td class="label">ACCOUNT</td>
                                <td>{{ $account ?: '-' }}</td>
                            </tr>
                        @else
                            <tr>
                                <td class="label">CUSTOMER</td>
                                <td>{{ $party ?: '-' }}</td>
                            </tr>
                            <tr>
                                <td class="label">DOC NO</td>
                                <td>{{ $docNo }}</td>
                            </tr>
                            <tr>
                                <td class="label tall">DESCRIPTION</td>
                                <td class="tall">{{ $description ?: '-' }}</td>
                            </tr>
                        @endif
                    </table>

                    <table class="sign">
                        <tr>
                            <th>PREPARED BY</th>
                            <th>APPROVE BY</th>
                        </tr>
                        <tr>
                            <td>{{ $preparedBy }}</td>
                            <td>{{ $approvedBy }}</td>
                        </tr>
                    </table>
                </div>
            </td>
        @endforeach
    </tr>
    </tbody>
</table>
</body>
</html>
