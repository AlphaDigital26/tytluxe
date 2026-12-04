@php
  $d = $invoice->details ?? [];
  $what = $invoice->type === 'flight'
      ? 'your flight '.($d['from'] ?? '').' → '.($d['to'] ?? '').(! empty($d['departure_date']) ? ' on '.\Illuminate\Support\Carbon::parse($d['departure_date'])->format('j M Y') : '')
      : 'your stay at '.($d['hotel_name'] ?? 'the hotel').(! empty($d['check_in']) ? ' from '.\Illuminate\Support\Carbon::parse($d['check_in'])->format('j M Y') : '');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Invoice {{ $invoice->number }}</title>
</head>
<body style="margin:0; padding:0; background:#f4f1eb; font-family: Arial, sans-serif; color:#333;">
  <div style="max-width:600px; margin:40px auto; padding:20px;">
    <div style="background:#fff; border-radius:12px; overflow:hidden; box-shadow:0 8px 40px rgba(0,0,0,0.10);">
      <div style="background:#0a0a0a; padding:30px 40px; text-align:center;">
        <div style="font-family: Georgia, serif; font-size:26px; font-weight:600; color:#d4af37; letter-spacing:3px; text-transform:uppercase;">{{ config('company.name') }}</div>
      </div>
      <div style="height:3px; background:#d4af37;"></div>
      <div style="padding:36px 40px;">
        <p style="font-family: Georgia, serif; font-size:22px; color:#111; margin:0 0 12px;">Your invoice</p>
        <p style="font-size:14px; margin:0 0 10px;">Hello {{ $invoice->customer_name }},</p>
        <p style="font-size:14px; line-height:1.7; color:#555; margin:0 0 20px;">Thank you for booking with us. Please find attached the invoice for {{ $what }}.</p>
        <table style="width:100%; border-collapse:collapse; font-size:13px; margin-bottom:20px;">
          <tr><td style="color:#888; padding:7px 0; border-bottom:1px solid #f0ece2;">Invoice no.</td><td style="text-align:right; padding:7px 0; border-bottom:1px solid #f0ece2;"><strong>{{ $invoice->number }}</strong></td></tr>
          <tr><td style="color:#888; padding:7px 0; border-bottom:1px solid #f0ece2;">Total</td><td style="text-align:right; padding:7px 0; border-bottom:1px solid #f0ece2;"><strong>INR {{ number_format((float) $invoice->total, 2) }}</strong></td></tr>
          @if($invoice->balanceDue() > 0)
          <tr><td style="color:#888; padding:7px 0;">Balance due</td><td style="text-align:right; padding:7px 0;"><strong>INR {{ number_format($invoice->balanceDue(), 2) }}</strong></td></tr>
          @endif
        </table>
      </div>
      <div style="background:#f9f7f3; padding:22px 40px; text-align:center; border-top:1px solid #ece8de; font-size:12px; color:#999; line-height:1.7;">
        Questions? Write to <a href="mailto:{{ config('company.email') }}" style="color:#b8932b;">{{ config('company.email') }}</a> or call / WhatsApp {{ config('company.phone') }}, quoting <strong>{{ $invoice->number }}</strong>.
      </div>
    </div>
  </div>
</body>
</html>
