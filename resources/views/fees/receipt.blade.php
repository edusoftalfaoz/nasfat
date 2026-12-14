<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
    h1 { font-size: 16px; margin: 0; } .muted { color: #666; }
    .head { text-align: center; border-bottom: 2px solid #c0392b; padding-bottom: 8px; margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; } td, th { padding: 4px 3px; text-align: left; }
    .items td, .items th { border-bottom: 1px solid #ddd; } .right { text-align: right; }
    .total { font-size: 14px; font-weight: bold; }
    .stamp { margin-top: 12px; padding: 6px; text-align: center; font-weight: bold; border: 2px solid {{ $payment->status === 'reversed' ? '#c0392b' : '#27ae60' }}; color: {{ $payment->status === 'reversed' ? '#c0392b' : '#27ae60' }}; }
</style>
</head>
<body>
<div class="head">
    <h1>{{ $school['school_name'] }}</h1>
    <div class="muted">{{ $school['school_address'] }} {{ $school['school_phone'] ? '· ' . $school['school_phone'] : '' }}</div>
    <div style="margin-top:6px"><strong>PAYMENT RECEIPT</strong></div>
</div>

<table>
    <tr><td class="muted">Receipt No.</td><td><strong>{{ $payment->receipt_no }}</strong></td><td class="muted">Date</td><td>{{ optional($payment->paid_at)->format('d M Y, H:i') }}</td></tr>
    <tr><td class="muted">Student</td><td><strong>{{ $invoice->student_name }}</strong></td><td class="muted">Class</td><td>{{ $invoice->class_name }}</td></tr>
    <tr><td class="muted">Invoice</td><td>{{ $invoice->invoice_no }}</td><td class="muted">Term</td><td>{{ trim($invoice->session . ' ' . $invoice->term) }}</td></tr>
    <tr><td class="muted">Method</td><td>{{ \App\Models\FeePayment::METHODS[$payment->method] ?? $payment->method }}{{ $payment->channel ? ' (' . $payment->channel . ')' : '' }}</td><td class="muted">Reference</td><td>{{ $payment->reference }}</td></tr>
</table>

<table class="items" style="margin-top:10px">
    <tr><th>Fee item</th><th class="right">Amount</th></tr>
    @foreach ($invoice->items as $item)
        <tr><td>{{ $item->name }}</td><td class="right">{{ \App\Support\Money::format($item->amount) }}</td></tr>
    @endforeach
    @if ((float) $invoice->discount > 0)
        <tr><td>Discount</td><td class="right">-{{ \App\Support\Money::format($invoice->discount) }}</td></tr>
    @endif
    <tr><td><strong>Invoice total</strong></td><td class="right"><strong>{{ \App\Support\Money::format($invoice->total) }}</strong></td></tr>
</table>

<table style="margin-top:10px">
    <tr><td class="total">Amount paid now</td><td class="right total">{{ \App\Support\Money::format($payment->amount) }}</td></tr>
    <tr><td class="muted">Total paid to date</td><td class="right">{{ \App\Support\Money::format($invoice->amount_paid) }}</td></tr>
    <tr><td class="muted">Outstanding balance</td><td class="right">{{ \App\Support\Money::format($invoice->balance) }}</td></tr>
</table>

<div class="stamp">{{ $payment->status === 'reversed' ? 'REVERSED' : 'PAID' }}</div>
<p class="muted" style="text-align:center;margin-top:8px">
    @if($payment->recorder) Received by {{ $payment->recorder->name }}. @endif
    This is a computer-generated receipt.
</p>
</body>
</html>
