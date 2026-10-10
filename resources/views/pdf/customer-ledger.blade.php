<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $customer->name }} - Customer Ledger</title>
    <style>
        @page { margin: 28px 30px 38px; }
        body { color: #172033; font-family: DejaVu Sans, sans-serif; font-size: 9px; }
        h1, h2, p { margin: 0; }
        .header { border-bottom: 3px solid {{ $business['theme_accent'] ?? '#4f46e5' }}; padding-bottom: 10px; }
        .business { font-size: 18px; font-weight: bold; }
        .title { float: right; font-size: 15px; margin-top: -20px; }
        .muted { color: #64748b; }
        .customer { font-size: 13px; font-weight: bold; margin-top: 12px; }
        .summary { border-collapse: separate; border-spacing: 8px 0; margin: 12px -8px 10px; width: calc(100% + 16px); }
        .summary td { background: #f1f5f9; border: 1px solid #dbe2ea; padding: 8px 9px; width: 20%; }
        .summary .label { color: #64748b; font-size: 8px; text-transform: uppercase; }
        .summary .value { font-size: 12px; font-weight: bold; margin-top: 3px; }
        table.ledger { border-collapse: collapse; table-layout: fixed; width: 100%; }
        .ledger thead { display: table-header-group; }
        .ledger tr { page-break-inside: avoid; }
        .ledger th { background: #1e293b; color: white; font-size: 8px; padding: 7px 6px; text-align: left; text-transform: uppercase; }
        .ledger td { border-bottom: 1px solid #dbe2ea; padding: 6px; vertical-align: top; word-break: break-word; }
        .right { text-align: right !important; white-space: nowrap; }
        .strong { font-weight: bold; }
        .product { margin-bottom: 2px; }
        .empty { color: #64748b; padding: 18px !important; text-align: center; }
        .footer { bottom: -26px; color: #64748b; font-size: 8px; left: 0; position: fixed; right: 0; text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <div class="business">{{ $business['business_name'] ?? config('app.name') }}</div>
        <div class="muted">{{ $business['business_address'] ?? '' }}</div>
        <div class="title">CUSTOMER LEDGER</div>
    </div>

    <div class="customer">{{ $customer->name }} <span class="muted">({{ $customer->customer_code }})</span></div>
    <p class="muted">Period: {{ \Carbon\CarbonImmutable::parse($from)->format($business['date_format'] ?? 'd-m-Y') }} to {{ \Carbon\CarbonImmutable::parse($to)->format($business['date_format'] ?? 'd-m-Y') }}</p>

    <table class="summary">
        <tr>
            <td><div class="label">Opening balance</div><div class="value">{{ $business['currency_symbol'] }}{{ number_format(abs($opening), 2) }} {{ $opening >= 0 ? 'Outstanding' : 'Advance' }}</div></td>
            <td><div class="label">Bill amount</div><div class="value">{{ $business['currency_symbol'] }}{{ number_format((float) $rows->sum('debit'), 2) }}</div></td>
            <td><div class="label">Payments / returns</div><div class="value">{{ $business['currency_symbol'] }}{{ number_format((float) $rows->sum('credit'), 2) }}</div></td>
            <td><div class="label">Outstanding</div><div class="value">{{ $business['currency_symbol'] }}{{ number_format(max(0, (float) $balance), 2) }}</div></td>
            <td><div class="label">Advance payment</div><div class="value">{{ $business['currency_symbol'] }}{{ number_format(max(0, -(float) $balance), 2) }}</div></td>
        </tr>
    </table>

    <table class="ledger">
        <colgroup>
            <col style="width: 8%"><col style="width: 14%"><col style="width: 23%"><col style="width: 11%">
            <col style="width: 11%"><col style="width: 12%"><col style="width: 11%"><col style="width: 10%">
        </colgroup>
        <thead><tr><th>Date</th><th>SKU / Type</th><th>Quantity x Rate = Amount</th><th>Bill / Receipt</th><th class="right">Bill Amount (+)</th><th class="right">Payment / Return (-)</th><th class="right">Outstanding</th><th class="right">Advance</th></tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>{{ $row['date']->format($business['date_format'] ?? 'd-m-Y') }}</td>
                    <td class="strong">
                        @if($row['products'] !== [])
                            @foreach(collect($row['products'])->pluck('sku')->unique() as $sku)<div class="product">{{ $sku }}</div>@endforeach
                        @else
                            {{ $row['sku'] }}
                        @endif
                    </td>
                    <td>
                        @if($row['products'] !== [])
                            @foreach($row['products'] as $product)<div class="product">{{ $product['quantity'] }} x {{ $business['currency_symbol'] }}{{ number_format($product['rate'], 2) }} = {{ $business['currency_symbol'] }}{{ number_format($product['amount'], 2) }}</div>@endforeach
                        @else
                            {{ $row['particulars'] }}
                        @endif
                    </td>
                    <td class="strong">{{ $row['reference'] }}</td>
                    <td class="right">{{ $row['debit'] > 0 ? $business['currency_symbol'].number_format($row['debit'], 2) : '-' }}</td>
                    <td class="right">{{ $row['credit'] > 0 ? $business['currency_symbol'].number_format($row['credit'], 2) : '-' }}</td>
                    <td class="right strong">{{ $row['outstanding'] > 0 ? $business['currency_symbol'].number_format($row['outstanding'], 2) : '-' }}</td>
                    <td class="right strong">{{ $row['advance'] > 0 ? $business['currency_symbol'].number_format($row['advance'], 2) : '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty">No bills, money received, or returns in this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">Generated {{ now()->format('d-m-Y H:i') }} - Deleted receipts are excluded.</div>
</body>
</html>
