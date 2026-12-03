@php($inr = fn (int $paise) => 'Rs. '.number_format($paise / 100, 2))
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2933; }
  h1 { font-size: 18px; margin: 0 0 4px; }
  .muted { color: #6b7280; }
  table { width: 100%; border-collapse: collapse; margin-top: 14px; }
  th, td { padding: 7px 8px; border-bottom: 1px solid #e5e7eb; text-align: left; }
  th { background: #f3f4f6; font-size: 10px; text-transform: uppercase; letter-spacing: .03em; }
  .r { text-align: right; }
  .total td { font-weight: bold; font-size: 12px; border-top: 2px solid #1f2933; }
  .grid { width: 100%; } .grid td { border: 0; vertical-align: top; padding: 0; }
</style>
</head>
<body>
  <table class="grid"><tr>
    <td>
      <h1>{{ $seller['gstin'] ? 'Tax Invoice' : 'Receipt' }}</h1>
      <div class="muted">{{ $seller['gstin'] ? 'Invoice' : 'Receipt' }} No: <strong>{{ $invoice->number }}</strong></div>
      <div class="muted">Date: {{ $invoice->issued_on->format('d M Y') }}</div>
      @if($seller['gstin'])<div class="muted">Place of supply (state code): {{ $invoice->place_of_supply }}</div>@endif
    </td>
    <td class="r">
      <strong>{{ $seller['name'] }}</strong><br>
      @if($seller['address']){{ $seller['address'] }}<br>@endif
      @if($seller['gstin'])GSTIN: {{ $seller['gstin'] }}@else<span class="muted">GSTIN: not registered</span>@endif
    </td>
  </tr></table>

  <p style="margin-top:16px"><span class="muted">Billed to</span><br><strong>{{ $invoice->billing_name }}</strong>
    @if($invoice->billing_gstin)<br>GSTIN: {{ $invoice->billing_gstin }}@endif</p>

  <table>
    <thead><tr><th>Description</th><th>SAC</th><th class="r">Amount</th></tr></thead>
    <tbody>
      <tr><td>{{ $invoice->description }}</td><td>998365</td><td class="r">{{ $inr($invoice->subtotal) }}</td></tr>
      @if($invoice->discount > 0)<tr><td>Discount</td><td></td><td class="r">- {{ $inr($invoice->discount) }}</td></tr>@endif
      <tr><td>Taxable value</td><td></td><td class="r">{{ $inr($invoice->subtotal - $invoice->discount) }}</td></tr>
      @if(! $seller['gstin'])
      @elseif($invoice->igst > 0)
        <tr><td>IGST</td><td></td><td class="r">{{ $inr($invoice->igst) }}</td></tr>
      @else
        <tr><td>CGST</td><td></td><td class="r">{{ $inr($invoice->cgst) }}</td></tr>
        <tr><td>SGST</td><td></td><td class="r">{{ $inr($invoice->sgst) }}</td></tr>
      @endif
      <tr class="total"><td>Total paid</td><td></td><td class="r">{{ $inr($invoice->total) }}</td></tr>
    </tbody>
  </table>
  <p class="muted" style="margin-top:18px">Payment reference: {{ $invoice->payment->gateway_payment_id ?? $invoice->payment->gateway_order_id }}.
    This is a computer-generated invoice.</p>
</body>
</html>
