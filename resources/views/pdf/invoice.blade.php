<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_number }}</title>
    <style>
        @@page{margin:24px}*{box-sizing:border-box}body{font-family:DejaVu Sans,sans-serif;color:#172033;font-size:10px;line-height:1.45}h1,h2,p{margin:0}.header{display:table;width:100%;border-bottom:3px solid #4f46e5;padding-bottom:14px}.brand,.document{display:table-cell;vertical-align:top}.brand{width:62%}.document{text-align:right}.logo{max-width:150px;max-height:65px;margin-bottom:8px}.muted{color:#64748b}.title{font-size:24px;letter-spacing:1px}.meta{display:table;width:100%;margin:18px 0}.box{display:table-cell;width:100%;vertical-align:top;border:1px solid #dbe2ea;padding:10px}.items{width:100%;border-collapse:collapse}.items th{background:#eef2ff;color:#3730a3;text-align:left;padding:8px;border-bottom:1px solid #c7d2fe}.items td{padding:8px;border-bottom:1px solid #e5e7eb;vertical-align:top}.right{text-align:right!important}.totals{margin-left:auto;margin-top:14px;width:46%;border-collapse:collapse}.totals td{padding:4px 7px}.totals .grand td{border-top:2px solid #172033;font-size:13px;font-weight:bold}.words{margin-top:12px;padding:9px;background:#f8fafc}.footer{position:fixed;bottom:0;left:0;right:0;border-top:1px solid #dbe2ea;padding-top:7px;text-align:center;color:#64748b}.sign{display:table;width:100%;margin-top:24px}.sign>div{display:table-cell;width:50%;vertical-align:bottom}.asset{max-width:105px;max-height:65px}.terms{margin-top:18px}.cancelled{position:fixed;top:43%;left:18%;font-size:70px;color:rgba(220,38,38,.13);transform:rotate(-28deg);font-weight:bold}
    </style>
</head>
<body>
@if ($invoice->status === 'cancelled')
    <div class="cancelled">CANCELLED</div>
@endif

<div class="header">
    <div class="brand">
        @if ($assets['logo_path'])
            <img class="logo" src="{{ $assets['logo_path'] }}">
        @endif
        <h2>{{ $invoice->business_name }}</h2>
        <p>{{ collect([$invoice->pdf_settings['business_phone'] ?? null, $invoice->pdf_settings['business_email'] ?? null, $invoice->pdf_settings['business_website'] ?? null])->filter()->join(' · ') }}</p>
        @if ($invoice->business_tax_id)
            <p><b>GSTIN / Tax ID:</b> {{ $invoice->business_tax_id }}</p>
        @endif
    </div>
    <div class="document">
        <h1 class="title">TAX INVOICE</h1>
        <p><b>{{ $invoice->invoice_number ?: 'DRAFT' }}</b></p>
        <p>Date: {{ $invoice->invoice_date->format($invoice->pdf_settings['date_format'] ?? 'd-m-Y') }}</p>
        @if($invoice->due_date)<p>Due: {{ $invoice->due_date->format($invoice->pdf_settings['date_format'] ?? 'd-m-Y') }}</p>@endif
        @if($invoice->reference)<p>Reference: {{ $invoice->reference }}</p>@endif
    </div>
</div>

<div class="meta">
    <div class="box">
        <b>Customer</b>
        <h2>{{ $invoice->customer_name }}</h2>
        <p>{{ $invoice->customer_phone }}</p>
        @if($invoice->billing_address)<p>{!! nl2br(e($invoice->billing_address)) !!}</p>@endif
        @if ($invoice->customer_tax_id)
            <p>GSTIN / Tax ID: {{ $invoice->customer_tax_id }}</p>
        @endif
    </div>
    @if($invoice->shipping_address)<div class="box"><b>Ship to</b><p>{!! nl2br(e($invoice->shipping_address)) !!}</p></div>@endif
</div>

<table class="items">
    <thead>
    <tr>
        <th>#</th><th>Description</th><th>HSN/SAC</th><th class="right">Qty</th><th class="right">Rate</th><th class="right">Tax</th><th class="right">Amount</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($invoice->items as $index => $item)
        <tr>
            <td>{{ $index + 1 }}</td>
            <td>
                <b>{{ $item->description }}</b>
                @if ($item->sku)
                    <br><span class="muted">SKU {{ $item->sku }}</span>
                @endif
            </td>
            <td>{{ $item->hsn_sac }}</td>
            <td class="right">{{ rtrim(rtrim($item->quantity, '0'), '.') }} {{ $item->unit_name }}</td>
            <td class="right">{{ number_format((float) $item->rate, 2) }}</td>
            <td class="right">
                {{ number_format((float) $item->tax_amount, 2) }}
                @if ((float) $item->tax_rate)
                    <br><span class="muted">{{ rtrim(rtrim($item->tax_rate, '0'), '.') }}% {{ $item->tax_inclusive ? 'included' : 'added' }}</span>
                @endif
            </td>
            <td class="right"><b>{{ number_format((float) $item->line_total, 2) }}</b></td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal</td><td class="right">{{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
    @if((float) $invoice->item_discount)<tr><td>Item discounts</td><td class="right">− {{ number_format((float) $invoice->item_discount, 2) }}</td></tr>@endif
    @if((float) $invoice->invoice_discount)<tr><td>Invoice discount</td><td class="right">− {{ number_format((float) $invoice->invoice_discount, 2) }}</td></tr>@endif
    <tr><td>Tax</td><td class="right">{{ number_format((float) $invoice->tax_total, 2) }}</td></tr>
    @if((float) $invoice->shipping_charge)<tr><td>Shipping</td><td class="right">{{ number_format((float) $invoice->shipping_charge, 2) }}</td></tr>@endif
    @foreach ($invoice->charges as $charge)
        <tr><td>{{ $charge->label }}</td><td class="right">{{ number_format((float) $charge->amount, 2) }}</td></tr>
    @endforeach
    @if ($invoice->charges->isEmpty() && (float) $invoice->additional_charge)
        <tr><td>Other charge</td><td class="right">{{ number_format((float) $invoice->additional_charge, 2) }}</td></tr>
    @endif
    @if ((float) $invoice->round_off)
        <tr><td>Round off</td><td class="right">{{ number_format((float) $invoice->round_off, 2) }}</td></tr>
    @endif
    <tr class="grand"><td>Grand total ({{ $invoice->pdf_settings['currency_code'] ?? 'INR' }})</td><td class="right">{{ $invoice->pdf_settings['currency_symbol'] ?? '₹' }}{{ number_format((float) $invoice->grand_total, 2) }}</td></tr>
    <tr><td>Balance due</td><td class="right"><b>{{ number_format((float) $invoice->balance_due, 2) }}</b></td></tr>
</table>

<div class="words"><b>Amount in words:</b> {{ $amountInWords }}</div>
@if ($invoice->notes)
    <div class="terms"><b>Notes</b><p>{!! nl2br(e($invoice->notes)) !!}</p></div>
@endif
@if ($invoice->terms)
    <div class="terms"><b>Terms and conditions</b><p>{!! nl2br(e($invoice->terms)) !!}</p></div>
@endif

<div class="sign">
    <div>
        @if ($assets['upi_qr_path'])
            <img class="asset" src="{{ $assets['upi_qr_path'] }}">
            <p>
                Scan to pay
                @if ($invoice->pdf_settings['upi_id'] ?? null)
                    : {{ $invoice->pdf_settings['upi_id'] }}
                @endif
            </p>
        @endif
        @if ($invoice->pdf_settings['bank_information'] ?? null)
            <p>{!! nl2br(e($invoice->pdf_settings['bank_information'])) !!}</p>
        @endif
    </div>
    <div class="right">
        @if ($assets['stamp_path'])
            <img class="asset" src="{{ $assets['stamp_path'] }}">
        @endif
        @if ($assets['signature_path'])
            <img class="asset" src="{{ $assets['signature_path'] }}">
        @endif
        <p>Authorised signatory</p>
    </div>
</div>

<div class="footer">{{ $invoice->pdf_settings['invoice_footer'] ?? 'Computer-generated invoice' }}</div>
</body>
</html>
