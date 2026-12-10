@extends('layouts.frontend')

@section('meta_title', 'Traveller Details — Travel Insurance | TYT Luxe')
@section('meta_robots', 'noindex, follow')

@php
  use Illuminate\Support\Carbon;
  $price = $option['price'];
  [$from, $to] = \App\Services\InsuranceBookingService::coverDates($search);
  $count = count($search['dobs']);
  $names = implode(', ', array_map(fn ($k) => \App\Support\InsuranceDestinations::name($k), $search['destinations']));
  $old = old('travellers', []);
  // Profiles often hold the full name in "name": don't repeat the surname.
  $lastName = trim((string) $user->last_name);
  $firstName = trim((string) $user->name);
  if ($lastName !== '' && \Illuminate\Support\Str::endsWith(mb_strtolower($firstName), ' '.mb_strtolower($lastName))) {
      $firstName = trim(mb_substr($firstName, 0, -mb_strlen($lastName)));
  }
@endphp

@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
@pageStyle('pages/insurance-review')
@endpush

@section('content')
<div class="br-hero">
  <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('insurance') }}" class="br-back">&larr; Back to plans</a>
  <p class="br-eyebrow">Travel insurance</p>
  <h1 class="br-title">{{ $option['insurer'] }} · {{ $option['coverage'] }} cover</h1>
  <p class="br-sub">{{ \App\Services\InsuranceBookingService::PLANS[$search['plan']] }} · {{ $names }} · {{ $from->format('j M Y') }} – {{ $to->format('j M Y') }} · {{ $count }} {{ $count === 1 ? 'traveller' : 'travellers' }}</p>
</div>

@if(session('booking_error'))
  <div class="br-alert" role="alert">{{ session('booking_error') }}</div>
@endif
@if($errors->any())
  <div class="br-alert" role="alert">{{ $errors->first() }}</div>
@endif
@if(! $configured)
  <div class="br-alert" role="alert">{{ \App\Support\InsuranceSettings::disabledMessage() }}</div>
@endif

<form method="POST" action="{{ route('insurance.book') }}" class="br-wrap" id="insBookForm" novalidate>
  @csrf
  <input type="hidden" name="search" value="{{ $searchId }}">
  <input type="hidden" name="plan" value="{{ $option['key'] }}">

  <div>
    <section class="br-section">
      <h2>Travellers</h2>
      <p class="ck-info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Enter names exactly as on each traveller's passport. The insurer prices each person by age, so dates of birth are fixed from your search.</p>

      @foreach($search['dobs'] as $i => $dob)
        @php
          $t = $old[$i] ?? [];
          $dobDate = Carbon::parse($dob);
          // Saved travellers with this date of birth can fill the form in one click.
          $matches = $travellers->filter(fn ($s) => $s->dob && Carbon::parse($s->dob)->isSameDay($dobDate));
          $isLead = $i === 0;
        @endphp
        <fieldset class="it-traveller">
          <legend>Traveller {{ $i + 1 }}@if($isLead) <span class="ck-opt">(policy holder)</span>@endif <span class="it-dob">Born {{ $dobDate->format('j M Y') }} · age {{ $dobDate->age }}</span></legend>

          @if($matches->isNotEmpty())
            <div class="br-field ck-saved">
              <label for="itSaved{{ $i }}">Fill from your travellers list</label>
              <select id="itSaved{{ $i }}" class="it-saved" data-index="{{ $i }}">
                <option value="">Choose a traveller…</option>
                @foreach($matches as $s)
                  <option value="{{ $s->id }}" data-title="{{ $s->title }}" data-first="{{ $s->first_name }}" data-last="{{ $s->last_name }}" data-gender="{{ ucfirst(strtolower((string) $s->gender)) }}" data-passport="{{ $s->passport_number }}">{{ trim($s->first_name.' '.$s->last_name) }}</option>
                @endforeach
              </select>
            </div>
          @endif

          <div class="br-row it-row">
            <div class="br-field it-title">
              <label for="itTitle{{ $i }}">Title <span class="ck-req">*</span></label>
              <select id="itTitle{{ $i }}" name="travellers[{{ $i }}][title]" required>
                @php $defaultTitle = $t['title'] ?? ($dobDate->age < 12 ? 'Master' : 'Mr'); @endphp
                @foreach(\App\Http\Controllers\InsuranceController::TITLES as $title)
                  <option value="{{ $title }}" @selected($defaultTitle === $title)>{{ $title }}</option>
                @endforeach
              </select>
            </div>
            <div class="br-field">
              <label for="itFirst{{ $i }}">First name <span class="ck-req">*</span></label>
              <input id="itFirst{{ $i }}" name="travellers[{{ $i }}][first_name]" value="{{ $t['first_name'] ?? ($isLead ? $firstName : '') }}" autocomplete="{{ $isLead ? 'given-name' : 'off' }}" required maxlength="50">
              @error("travellers.$i.first_name")<span class="br-field-error">{{ $message }}</span>@enderror
            </div>
            <div class="br-field">
              <label for="itLast{{ $i }}">Last name <span class="ck-req">*</span></label>
              <input id="itLast{{ $i }}" name="travellers[{{ $i }}][last_name]" value="{{ $t['last_name'] ?? ($isLead ? $user->last_name : '') }}" autocomplete="{{ $isLead ? 'family-name' : 'off' }}" required maxlength="50">
              @error("travellers.$i.last_name")<span class="br-field-error">{{ $message }}</span>@enderror
            </div>
            <div class="br-field">
              <label for="itGender{{ $i }}">Gender <span class="ck-req">*</span></label>
              <select id="itGender{{ $i }}" name="travellers[{{ $i }}][gender]" required>
                <option value="">Select</option>
                @foreach(['Male', 'Female'] as $g)
                  <option value="{{ $g }}" @selected(($t['gender'] ?? null) === $g)>{{ $g }}</option>
                @endforeach
              </select>
              @error("travellers.$i.gender")<span class="br-field-error">{{ $message }}</span>@enderror
            </div>
            <div class="br-field it-passport">
              <label for="itPassport{{ $i }}">Passport number <span class="ck-opt">(recommended)</span></label>
              <input id="itPassport{{ $i }}" name="travellers[{{ $i }}][passport]" value="{{ $t['passport'] ?? '' }}" maxlength="20" autocomplete="off" style="text-transform:uppercase">
              @error("travellers.$i.passport")<span class="br-field-error">{{ $message }}</span>@enderror
            </div>
          </div>

          <details class="it-nominee" @if(!empty($t['nominee_name'])) open @endif>
            <summary>Add a nominee <span class="ck-opt">(optional — the legal heir if left blank)</span></summary>
            <div class="br-row">
              <div class="br-field">
                <label for="itNominee{{ $i }}">Nominee's full name</label>
                <input id="itNominee{{ $i }}" name="travellers[{{ $i }}][nominee_name]" value="{{ $t['nominee_name'] ?? '' }}" maxlength="80" autocomplete="off">
                @error("travellers.$i.nominee_name")<span class="br-field-error">{{ $message }}</span>@enderror
              </div>
              <div class="br-field">
                <label for="itRelation{{ $i }}">Relationship</label>
                <select id="itRelation{{ $i }}" name="travellers[{{ $i }}][nominee_relation]">
                  @foreach(\App\Services\InsuranceBookingService::NOMINEE_RELATIONS as $key => $label)
                    <option value="{{ $key }}" @selected(($t['nominee_relation'] ?? 'LEGAL_HEIR') === $key)>{{ $label }}</option>
                  @endforeach
                </select>
              </div>
            </div>
          </details>
        </fieldset>
      @endforeach
    </section>

    <section class="br-section">
      <h2>Contact Details</h2>
      <p class="ck-info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> The policy documents are sent to this email address.</p>
      <div class="br-row">
        <div class="br-field">
          <label for="itEmail">Email address <span class="ck-req">*</span></label>
          <input id="itEmail" type="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="email" required>
          @error('email')<span class="br-field-error">{{ $message }}</span>@enderror
        </div>
        <div class="br-field">
          <label for="itPhone">Phone number <span class="ck-req">*</span></label>
          <div class="br-phone">
            <select name="phone_code" aria-label="Country code">
              @foreach(['91' => '🇮🇳 +91', '971' => '🇦🇪 +971', '1' => '🇺🇸 +1', '44' => '🇬🇧 +44', '65' => '🇸🇬 +65', '61' => '🇦🇺 +61', '966' => '🇸🇦 +966', '974' => '🇶🇦 +974'] as $code => $label)
                <option value="{{ $code }}" @selected(old('phone_code', '91') == $code)>{{ $label }}</option>
              @endforeach
            </select>
            <input id="itPhone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" autocomplete="tel-national" inputmode="tel" required>
          </div>
          @error('phone')<span class="br-field-error">{{ $message }}</span>@enderror
        </div>
        <div class="br-field">
          <label for="itPin">PIN code <span class="ck-opt">(optional)</span></label>
          <input id="itPin" name="pin_code" value="{{ old('pin_code') }}" inputmode="numeric" maxlength="6" autocomplete="postal-code" placeholder="e.g. 110001">
          @error('pin_code')<span class="br-field-error">{{ $message }}</span>@enderror
        </div>
      </div>
    </section>

    <label class="br-accept ck-confirm">
      <input type="checkbox" name="accept" value="1" @checked(old('accept')) required>
      <span>I confirm the details above are correct, every traveller is in good health and has agreed to this policy, and I accept the insurer's policy terms and the <a href="{{ route('terms') }}" target="_blank" style="color:var(--gold-light)">Terms &amp; Conditions</a>. I authorise TYT Luxe to share these details with the insurer to issue the policy.</span>
    </label>
    @error('accept')<p class="br-field-error" style="margin:-8px 0 12px;">{{ $message }}</p>@enderror
    <div class="ck-pay-row">
      <button type="submit" class="br-submit ck-pay" @disabled(! $configured)>Pay Now &rarr;</button>
    </div>
  </div>

  <aside class="br-summary">
    <h3 class="ck-sum-title">Price Breakup</h3>
    @php
      // Whole rupees, like the cab breakup: lines always add up to the total,
      // with the rounding inside the service fee.
      $total = (int) round($price['total']);
      $management = (int) round($price['markup']);
      $premium = (int) round($price['supplier']);
      $netFare = $premium + $management;
      $otherFees = $total - $netFare;
      $gst = (int) round($price['gst']);
      $serviceFee = $otherFees - $gst;
    @endphp
    <div class="br-line ck-strong"><span>Net fare</span><span>&#8377;{{ number_format($netFare) }}</span></div>
    <div class="br-line ck-sub"><span>Premium ({{ $count }} {{ $count === 1 ? 'traveller' : 'travellers' }}, incl. insurer's GST)</span><span>&#8377;{{ number_format($premium) }}</span></div>
    <div class="br-line ck-sub"><span>Management Fee</span><span>&#8377;{{ number_format($management) }}</span></div>
    <div class="br-line ck-strong"><span>Other fees</span><span>&#8377;{{ number_format($otherFees) }}</span></div>
    <div class="br-line ck-sub"><span>Service Fee</span><span>&#8377;{{ number_format($serviceFee) }}</span></div>
    @if($gst > 0)
      <div class="br-line ck-sub"><span>GST</span><span>&#8377;{{ number_format($gst) }}</span></div>
    @endif
    <div class="br-line total"><span>Total amount</span><span>&#8377;{{ number_format($total) }}</span></div>
    <div class="br-refund">✓ Cancel online up to 24 hours before cover starts</div>
    <p class="br-note">Secure payment by Razorpay. Your policy is issued straight after payment; if the insurer can't issue it, you get a full refund automatically.</p>
  </aside>
</form>
@endsection

@push('scripts')
@pageScript('pages/insurance-review')
@endpush
