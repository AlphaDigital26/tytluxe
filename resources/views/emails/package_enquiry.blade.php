<!doctype html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f5f3ee;font-family:Arial,Helvetica,sans-serif;color:#1a1a1a;">
  <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:10px;padding:24px;border-top:4px solid #c9a84c;">
    <h2 style="margin:0 0 4px;font-size:20px;">New package enquiry</h2>
    <p style="margin:0 0 18px;color:#666;font-size:13px;">ENQ-{{ $enquiry->id }} · {{ $enquiry->created_at?->format('d M Y, g:i A') }}</p>

    <table cellpadding="6" style="width:100%;border-collapse:collapse;font-size:14px;">
      <tr><td style="color:#666;width:140px;">Package</td><td><strong>{{ $package?->title ?? 'Package #'.$enquiry->reference_id }}</strong></td></tr>
      <tr><td style="color:#666;">Name</td><td>{{ $enquiry->name }}</td></tr>
      <tr><td style="color:#666;">Phone</td><td><a href="tel:{{ preg_replace('/[^\d+]/', '', $enquiry->phone) }}">{{ $enquiry->phone }}</a></td></tr>
      @if(filled($enquiry->email))
        <tr><td style="color:#666;">Email</td><td><a href="mailto:{{ $enquiry->email }}">{{ $enquiry->email }}</a></td></tr>
      @endif
      <tr><td style="color:#666;">Preferred date</td><td>{{ $enquiry->travel_date_from ? \Illuminate\Support\Carbon::parse($enquiry->travel_date_from)->format('d M Y') : 'Flexible' }}</td></tr>
      <tr><td style="color:#666;">Travellers</td><td>{{ $enquiry->pax_adults }} adult{{ $enquiry->pax_adults == 1 ? '' : 's' }}@if($enquiry->pax_children), {{ $enquiry->pax_children }} child{{ $enquiry->pax_children == 1 ? '' : 'ren' }}@endif</td></tr>
      @if(filled($enquiry->notes))
        <tr><td style="color:#666;vertical-align:top;">Notes</td><td style="white-space:pre-line;">{{ $enquiry->notes }}</td></tr>
      @endif
    </table>

    <p style="margin:20px 0 0;font-size:13px;color:#666;">Open the admin → Enquiries to update its status after you contact the guest.</p>
  </div>
</body>
</html>
