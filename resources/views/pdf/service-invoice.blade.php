<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1f2933; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border-bottom: 1px solid #d9e2ec; text-align: left; padding: 6px; }
        .right { text-align: right; }
    </style>
</head>
<body>
    @if (is_string($logo) && $logo !== '')
        <img src="{{ $logo }}" alt="" style="height: 48px;">
    @endif
    <h1>{{ $company->name }}</h1>
    <p>Invoice {{ $invoice->number }}</p>
    <p>{{ $invoice->billing_name }}<br>{{ $invoice->billing_line_1 }}<br>{{ $invoice->billing_city }} {{ $invoice->billing_region }} {{ $invoice->billing_postal_code }}</p>
    <table>
        <thead>
            <tr><th>Description</th><th class="right">Qty</th><th class="right">Amount</th></tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                <tr>
                    <td>{{ $item->description }}</td>
                    <td class="right">{{ $item->quantity }}</td>
                    <td class="right">{{ number_format($item->line_total_cents / 100, 2) }} {{ $invoice->currency }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="right">Subtotal {{ number_format($invoice->subtotal_cents / 100, 2) }} {{ $invoice->currency }}</p>
    <p class="right">Tax {{ number_format($invoice->tax_cents / 100, 2) }} {{ $invoice->currency }}</p>
    <p class="right">Total {{ number_format($invoice->total_cents / 100, 2) }} {{ $invoice->currency }}</p>
    <p class="right">Paid {{ number_format($invoice->amount_paid_cents / 100, 2) }} {{ $invoice->currency }}</p>
</body>
</html>
