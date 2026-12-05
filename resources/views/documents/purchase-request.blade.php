<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Purchase Request {{ $purchaseVoucher->pv_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #111; font-size: 11px; line-height: 1.35; }
        table { border-collapse: collapse; width: 100%; }
        @page { size: A4 portrait; margin: 10mm; }

        .brand { width: 100%; margin-bottom: 4px; }
        .brand td { vertical-align: middle; }
        .brand img { width: 48px; height: 48px; }
        .title { text-align: center; font-size: 20px; font-weight: 700; letter-spacing: 1px; }
        .pr-no { text-align: center; font-size: 12px; font-weight: 700; margin: 2px 0 8px; }

        .meta td { padding: 3px 4px; border: 1px solid #111; }
        .meta .label { width: 17%; font-weight: 700; background: #efefef; }
        .meta .value { width: 33%; }

        .items { margin-top: 8px; }
        .items th, .items td { border: 1px solid #111; padding: 4px 5px; }
        .items th { background: #efefef; text-align: center; font-weight: 700; }
        .items td { height: 22px; }
        .col-no { width: 6%; text-align: center; }
        .col-name { width: 30%; }
        .col-spec { width: 30%; }
        .col-brand { width: 14%; }
        .col-qty { width: 10%; text-align: center; }
        .col-unit { width: 10%; text-align: center; }
    </style>
</head>
<body>
    <table class="brand">
        <tr>
            <td style="width: 56px;">
                @if ($logoDataUri)
                    <img src="{{ $logoDataUri }}" alt="PT Denki Automa Indonesia">
                @endif
            </td>
            <td class="title">PURCHASE REQUEST</td>
            <td style="width: 56px;"></td>
        </tr>
    </table>
    <div class="pr-no">PR NO: {{ $purchaseVoucher->pv_number }}</div>

    <table class="meta">
        <tr>
            <td class="label">PROJECT</td>
            <td class="value">{{ $projectName ?: '-' }}</td>
            <td class="label">REQUEST DATE</td>
            <td class="value">{{ $purchaseVoucher->created_at?->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td class="label">KODE PROJECT</td>
            <td class="value">{{ $purchaseVoucher->project_code ?: '-' }}</td>
            <td class="label">DUE DATE</td>
            <td class="value">{{ $purchaseVoucher->required_date?->format('d/m/Y') ?? '-' }}</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th class="col-no">NO</th>
                <th class="col-name">NAME OF PART</th>
                <th class="col-spec">SPECIFICATION</th>
                <th class="col-brand">BRAND</th>
                <th class="col-qty">QTY</th>
                <th class="col-unit">UNIT</th>
            </tr>
        </thead>
        <tbody>
            @php
                $rows = $purchaseVoucher->items->values();
                $displayRows = max(25, $rows->count());
            @endphp
            @for ($i = 0; $i < $displayRows; $i++)
                @php $item = $rows->get($i); @endphp
                <tr>
                    <td class="col-no">{{ $i + 1 }}</td>
                    <td class="col-name">{{ $item ? trim(($item->part?->part_number ?? '-') . ' - ' . ($item->part?->name ?? '-')) : '' }}</td>
                    <td class="col-spec">{{ $item ? ($item->specification ?: $item->part?->description) : '' }}</td>
                    <td class="col-brand">{{ $item?->brand }}</td>
                    <td class="col-qty">{{ $item ? rtrim(rtrim(number_format((float) $item->quantity, 4, '.', ''), '0'), '.') : '' }}</td>
                    <td class="col-unit">{{ $item ? strtoupper((string) ($item->unit ?? 'PCS')) : '' }}</td>
                </tr>
            @endfor
        </tbody>
    </table>
</body>
</html>
