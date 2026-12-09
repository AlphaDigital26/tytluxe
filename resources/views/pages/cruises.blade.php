@extends('layouts.frontend')

@section('meta_title', 'Premium Cruises — Cordelia & International Cruise Packages | TYT Luxe')
@section('meta_description', 'Explore handpicked cruise packages with TYT Luxe — Cordelia cruises, Mediterranean voyages, scenic coastal getaways and luxury cruise experiences. Veg & Jain friendly options available.')

@push('styles')
@pageStyle('pages/cruises')
@endpush

@section('content')

<div class="tyt-cruises">

<!-- HERO with brochure images slideshow -->
<x-hero-carousel 
  :slides="$heroImages"
  :eyebrow="$heroEyebrow"
  :title="$heroTitle"
  :subtitle="$heroSubtitle"
  :ctaText="$heroCtaText"
  ctaLink="#tc-booking"
/>

<!-- SHIP STATS BAND -->
<div class="tc-ship-band">
  <div class="tc-ship-stats">
    @foreach($shipStats as $stat)
    <div class="tc-ship-stat">
      <span class="tc-ship-stat-num">{{ $stat['value'] }}</span>
      <span class="tc-ship-stat-lbl">{{ $stat['label'] }}</span>
    </div>
    @endforeach
  </div>
</div>

<!-- DESTINATIONS -->
<section class="tc-section-full tc-dark">
  <div class="tc-inner" style="padding-top:0;padding-bottom:0;">
    <div class="tc-section" style="padding-bottom:40px;">
      <p class="tc-label" style="color:#b8935a;">{{ $destinationsLabel }}</p>
      <h2 class="tc-h2 tc-h2-light">{{ $destinationsHeading }}</h2>
      <div class="tc-divider"></div>
    </div>
  </div>
  <div class="tc-dest-grid">
    @foreach($destinationCards as $card)
    <div class="tc-dest-card">
      @if(!empty($card['resolved_image']))
        <img src="{{ $card['resolved_image'] }}" alt="{{ $card['city'] }}" loading="lazy">
      @endif
      <div class="tc-dest-overlay"></div>
      <div class="tc-dest-info">
        <span class="tc-dest-city">{{ $card['city'] }}</span>
        <span class="tc-dest-tag">{{ $card['tag'] }}</span>
      </div>
    </div>
    @endforeach
  </div>
</section>

<!-- EXPERIENCE TABS -->
<section class="tc-section tc-cream">
  <p class="tc-label">Life Onboard</p>
  <h2 class="tc-h2">Everything You Could Ever Want</h2>
  <div class="tc-divider"></div>

  <div class="tc-exp-tabs">
    <button class="tc-exp-tab active" onclick="tcTab(this,'dining')">Dining</button>
    <button class="tc-exp-tab" onclick="tcTab(this,'entertainment')">Entertainment</button>
    <button class="tc-exp-tab" onclick="tcTab(this,'bars')">Bars &amp; Lounges</button>
    <button class="tc-exp-tab" onclick="tcTab(this,'indulgence')">Indulgence</button>
    <button class="tc-exp-tab" onclick="tcTab(this,'events')">Events</button>
  </div>

  <!-- DINING -->
  <div class="tc-exp-panel active" id="tc-panel-dining">
    @if($diningIntro)
    <p style="font-size:.9rem;color:#777;line-height:1.8;margin-bottom:36px;max-width:720px;">{{ $diningIntro }}</p>
    @endif
    <div class="tc-dining-grid">
      @foreach($diningItems as $item)
      <div class="tc-dining-card">
        @if(!empty($item['resolved_image']))
          <img src="{{ $item['resolved_image'] }}" alt="{{ $item['name'] }}" loading="lazy">
        @endif
        <div class="tc-dining-card-body"><h3>{{ $item['name'] }}</h3><p>{!! clean($item['description'], 'rich_text') !!}</p></div>
      </div>
      @endforeach
    </div>
  </div>

  <!-- ENTERTAINMENT -->
  <div class="tc-exp-panel" id="tc-panel-entertainment">
    @if($entertainmentIntro)
    <p style="font-size:.9rem;color:#777;line-height:1.8;margin-bottom:36px;max-width:720px;">{{ $entertainmentIntro }}</p>
    @endif
    <div class="tc-exp-grid">
      @foreach($entertainmentItems as $item)
      <div class="tc-exp-card">
        <div class="tc-exp-card-icon">{!! \App\Support\StripIcons::svg($item['icon'] ?? null) !!}</div>
        <h3>{{ $item['name'] }}</h3>
        <p>{!! clean($item['description'], 'rich_text') !!}</p>
      </div>
      @endforeach
    </div>
  </div>

  <!-- BARS -->
  <div class="tc-exp-panel" id="tc-panel-bars">
    @if($barsIntro)
    <p style="font-size:.9rem;color:#777;line-height:1.8;margin-bottom:36px;max-width:720px;">{{ $barsIntro }}</p>
    @endif
    <div class="tc-exp-grid">
      @foreach($barsItems as $item)
      <div class="tc-exp-card">
        <div class="tc-exp-card-icon">{!! \App\Support\StripIcons::svg($item['icon'] ?? null) !!}</div>
        <h3>{{ $item['name'] }}</h3>
        <p>{!! clean($item['description'], 'rich_text') !!}</p>
      </div>
      @endforeach
    </div>
  </div>

  <!-- INDULGENCE -->
  <div class="tc-exp-panel" id="tc-panel-indulgence">
    @if($indulgenceIntro)
    <p style="font-size:.9rem;color:#777;line-height:1.8;margin-bottom:36px;max-width:720px;">{{ $indulgenceIntro }}</p>
    @endif
    <div class="tc-exp-grid">
      @foreach($indulgenceItems as $item)
      <div class="tc-exp-card">
        <div class="tc-exp-card-icon">{!! \App\Support\StripIcons::svg($item['icon'] ?? null) !!}</div>
        <h3>{{ $item['name'] }}</h3>
        <p>{!! clean($item['description'], 'rich_text') !!}</p>
      </div>
      @endforeach
    </div>
  </div>

  <!-- EVENTS -->
  <div class="tc-exp-panel" id="tc-panel-events">
    <div class="tc-exp-grid">
      @foreach($eventsItems as $item)
      <div class="tc-exp-card">
        <div class="tc-exp-card-icon">{!! \App\Support\StripIcons::svg($item['icon'] ?? null) !!}</div>
        <h3>{{ $item['name'] }}</h3>
        <p>{!! clean($item['description'], 'rich_text') !!}</p>
      </div>
      @endforeach
    </div>
  </div>
</section>

<!-- ACCOMMODATION — pulled from DB cruise cabin types -->
@if($cabinTypes->isNotEmpty())
<section class="tc-section-full tc-dark" style="padding-top:88px;padding-bottom:88px;">
  <div class="tc-inner">
    <p class="tc-label" style="color:#b8935a;">Your Home at Sea</p>
    <h2 class="tc-h2 tc-h2-light">Choose Your Stateroom</h2>
    <div class="tc-divider"></div>
    <div class="tc-cabin-grid">
      @foreach($cabinTypes as $cabin)
      <div class="tc-cabin-card">
        @if($cabin->resolved_image)
          <img src="{{ $cabin->resolved_image }}" alt="{{ $cabin->name }}" loading="lazy">
        @endif
        <div class="tc-cabin-card-body">
          @if($cabin->tier_label)
            <div class="tc-cabin-tier">{{ $cabin->tier_label }}</div>
          @endif
          <h3>{{ $cabin->name }}</h3>
          @if($cabin->description)
            <p>{!! clean($cabin->description, 'rich_text') !!}</p>
          @endif
          @if($cabin->size_info)
            <span class="tc-cabin-size">{{ $cabin->size_info }}</span>
          @endif
        </div>
      </div>
      @endforeach
    </div>
  </div>
</section>
@endif

<!-- BOOKING FORM -->
<section class="tc-section tc-cream" id="tc-booking">
  <p class="tc-label">Plan Your Voyage</p>
  <h2 class="tc-h2">Book Your Cruise</h2>
  <div class="tc-divider"></div>
  <div class="tc-form-wrap">
    <div class="tc-form-grid">

      <div class="tc-form-sec">Voyage Details</div>

      <div class="tc-fg">
        <label>Departure Port</label>
        <select aria-label="Departure Port">
          <option value="">Select Port</option>
          @foreach($bookingPorts as $port)
            <option>{{ $port }}</option>
          @endforeach
        </select>
      </div>
      <div class="tc-fg">
        <label>Destination</label>
        <select aria-label="Destination">
          <option value="">Select Destination</option>
          @foreach($bookingDestinations as $dest)
            <option>{{ $dest }}</option>
          @endforeach
        </select>
      </div>
      <div class="tc-fg">
        <label>Travel Date</label>
        <input type="date" aria-label="Travel Date" onclick="this.showPicker()">
      </div>
      <div class="tc-fg">
        <label>Duration</label>
        <select aria-label="Duration">
          <option>2 Nights / 3 Days</option>
          <option>3 Nights / 4 Days</option>
          <option>4 Nights / 5 Days</option>
          <option>5 Nights / 6 Days</option>
          <option>7 Nights / 8 Days</option>
        </select>
      </div>
      @if($cabinTypes->isNotEmpty())
      <div class="tc-fg">
        <label>Cabin Type</label>
        <select aria-label="Cabin Type">
          @foreach($cabinTypes as $cabin)
            <option>{{ $cabin->name }}</option>
          @endforeach
        </select>
      </div>
      @endif
      <div class="tc-fg">
        <label>No. of Guests</label>
        <select aria-label="No. of Guests">
          <option>1 Guest</option>
          <option>2 Guests</option>
          <option>3 Guests</option>
          <option>4 Guests</option>
          <option>5+ Guests / Group</option>
        </select>
      </div>

      <div class="tc-form-divider"></div>
      <div class="tc-form-sec">Your Details</div>

      <div class="tc-fg">
        <label>Full Name</label>
        <input type="text" placeholder="Your full name">
      </div>
      <div class="tc-fg">
        <label>Phone / WhatsApp</label>
        <input type="tel" placeholder="{{ $company['phone'] }}">
      </div>
      <div class="tc-fg">
        <label>Email Address</label>
        <input type="email" placeholder="you@email.com">
      </div>
      <div class="tc-fg" style="grid-column:1/-1">
        <label>Special Requests (optional)</label>
        <textarea placeholder="Dietary requirements, anniversary celebration, wheelchair access, Jain / vegetarian meals, etc."></textarea>
      </div>

      <div class="tc-form-submit-row">
        <button class="tc-submit-btn" onclick="tcSubmit()">Request a Quote &rarr;</button>
      </div>
    </div>
  </div>
</section>

<!-- TRUST STRIP -->
@if(!empty($trustItems))
<div class="tc-trust">
  <div class="tc-trust-inner">
    @foreach($trustItems as $item)
    <div class="tc-trust-item">
      <span class="tc-trust-icon">{!! \App\Support\StripIcons::svg($item['icon'] ?? null) !!}</span>
      <div>
        <div class="tc-trust-title">{{ $item['title'] }}</div>
        <div class="tc-trust-desc">{{ $item['desc'] ?? '' }}</div>
      </div>
    </div>
    @endforeach
  </div>
</div>
@endif

</div><!-- end .tyt-cruises -->

@endsection

@push('scripts')
<script>
function tcTab(btn, panel) {
  document.querySelectorAll('.tc-exp-tab').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.tc-exp-panel').forEach(p => p.classList.remove('active'));
  btn.classList.add('active');
  document.getElementById('tc-panel-' + panel).classList.add('active');
  // Keep the open tab in the address (#tab-bars) so a refresh or a shared
  // link reopens it; replaceState adds no history entry and doesn't scroll.
  history.replaceState(null, '', panel === 'dining' ? location.pathname + location.search : '#tab-' + panel);
}
(function () {
  var m = location.hash.match(/^#tab-([a-z]+)$/);
  var btn = m && document.querySelector('.tc-exp-tab[onclick*="\'' + m[1] + '\'"]');
  if (btn && document.getElementById('tc-panel-' + m[1])) tcTab(btn, m[1]);
})();
async function tcSubmit() {
  const req = document.querySelectorAll('.tc-form-wrap input[type="text"], .tc-form-wrap input[type="email"], .tc-form-wrap input[type="tel"]');
  let ok = true;
  req.forEach(function(i){ 
      if(!i.value.trim()){i.style.borderColor='#c0392b';ok=false;}
      else{i.style.borderColor='';} 
  });
  
  if(!ok) {
      showToast('Validation Error', 'Please fill in your name, phone and email to continue.', 'error');
      return;
  }

  const inputs = document.querySelectorAll('.tc-form-wrap input, .tc-form-wrap textarea');
  const btn = document.querySelector('.tc-submit-btn');
  const originalText = btn.textContent;
  btn.textContent = 'Sending...';
  btn.disabled = true;
  
  try {
      await postEnquiry("{{ route('enquiries.store') }}", {
          method: 'POST',
          headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': '{{ csrf_token() }}'
          },
          body: JSON.stringify({
              vertical: 'cruise',
              reference_id: 0,
              name: inputs[0].value,
              phone: inputs[1].value,
              email: inputs[2].value,
              message: inputs[3].value
          })
      });
      showToast('Enquiry Sent', 'Thank you! Our cruise specialist will WhatsApp you within 2 hours with the best options for your voyage.');
      inputs.forEach(i => i.value = '');
      btn.textContent = originalText;
      btn.disabled = false;
  } catch (error) {
      console.error(error);
      showToast('Error', error.message, 'error');
      btn.textContent = originalText;
      btn.disabled = false;
  }
}
</script>
@endpush
