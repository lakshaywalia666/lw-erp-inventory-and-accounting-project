<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $payment->receipt_number }}</title>
    <style>@page{margin:35px}body{font-family:DejaVu Sans,sans-serif;color:#172033;font-size:12px}.head{border-bottom:3px solid #4f46e5;padding-bottom:14px}.right{text-align:right}.muted{color:#64748b}.receipt{margin-top:25px;border:1px solid #dbe2ea;border-radius:8px;padding:22px}.amount{font-size:28px;font-weight:bold}.grid{width:100%;border-collapse:collapse;margin-top:20px}.grid td{padding:8px;border-bottom:1px solid #eef2f7}.footer{margin-top:35px;border-top:1px solid #dbe2ea;padding-top:10px;text-align:center;color:#64748b}</style>
</head>
<body>
    <div class="head"><h1>{{ $business['business_name'] ?? config('app.name') }}</h1><p class="muted">{{ $business['business_address'] ?? '' }}</p><h2 class="right">PAYMENT RECEIPT</h2></div>
    <div class="receipt">
        <p>Received from</p>
        <h2>{{ $payment->customer?->name ?? $payment->supplier?->name }}</h2>
        <p>{{ $payment->customer?->primary_phone ?? $payment->supplier?->phone }}</p>
        <p class="amount">{{ $business['currency_symbol'] ?? '₹' }}{{ number_format((float) $payment->amount, 2) }}</p>
        <p>{{ $amountInWords }}</p>
        <table class="grid">
            <tr><td>Receipt number</td><td class="right"><b>{{ $payment->receipt_number }}</b></td></tr>
            <tr><td>Date</td><td class="right">{{ $payment->payment_date->format($business['date_format'] ?? 'd-m-Y') }}</td></tr>
            <tr><td>Payment method</td><td class="right">{{ $payment->method->name }}</td></tr>
            <tr><td>Reference</td><td class="right">{{ $payment->reference ?: '—' }}</td></tr>
        </table>
        @if($payment->notes)<p><b>Notes:</b> {{ $payment->notes }}</p>@endif
    </div>
    <div class="footer">Computer-generated receipt · {{ $business['business_phone'] ?? '' }} {{ $business['business_email'] ?? '' }}</div>
</body>
</html>
