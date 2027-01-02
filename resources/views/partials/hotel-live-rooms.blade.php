{{-- Live TripJack room list. Rendered in the page, or fetched after it
     opens (HotelController::hotelRooms) so the page never waits on TripJack. --}}
    <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap; margin-bottom:24px;">
      <h2 class="hd-section-title" style="margin:0;">Room Types</h2>
      @if(($liveOptions ?? collect())->isNotEmpty())
      @php
        // As on TripJack: one room card per room, the same offer from several
        // suppliers shown once (cheapest; the rest under "More options").
        $roomGroups = \App\Support\RoomOptionGroups::build(collect($liveOptions));
      @endphp
      <span class="hd-room-count" id="hdRoomCount" data-total="{{ $roomGroups['total'] }}">Showing results of {{ $roomGroups['total'] }} of {{ $roomGroups['total'] }} room {{ Str::plural('option', $roomGroups['total']) }}</span>
      @endif
      <button type="button" onclick="document.getElementById('hdSearchModifierWrap')?.scrollIntoView({behavior:'smooth', block:'center'}); document.getElementById('hdModCheckIn')?.click();" style="margin-left:auto; background:rgba(201,168,76,0.12); border:1px solid rgba(201,168,76,0.35); color:var(--gold); font-family:'Jost',sans-serif; font-size:12.5px; font-weight:600; padding:7px 16px; border-radius:100px; cursor:pointer; display:inline-flex; align-items:center; gap:7px; transition:all 0.2s ease;">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
        Change Dates &amp; Guests
      </button>
    </div>

    @if(!empty($ratesDeferred))
    {{-- Filled in right after the page opens (hotel-details-3.js). --}}
    <div class="hd-rates-loading hd-rates-loading-rooms" id="hdRatesLoading" role="status">
      <span class="hd-rates-spinner" aria-hidden="true"></span>
      <span>Checking live rooms and prices for your dates…</span>
    </div>
    <noscript>
      <div class="hd-rates-loading hd-rates-loading-rooms">Please turn on JavaScript to see live rooms and prices.</div>
    </noscript>
    @elseif(($liveOptions ?? collect())->isNotEmpty())
    @php
      $roomMealPlans = $roomGroups['mealPlans'];
    @endphp
    <div class="hd-room-toolbar" id="hdRoomToolbar">
      <label class="hd-room-search">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
        <input type="search" id="hdRoomSearch" placeholder="Search by Room Type/Room Category" autocomplete="off" aria-label="Search by room type or room category">
      </label>
      <div class="hd-room-chips">
        <button type="button" class="hd-room-chip" data-filter="refundable" aria-pressed="false">Refundable</button>
        <button type="button" class="hd-room-chip" data-filter="breakfast" aria-pressed="false">Breakfast Included</button>
        <button type="button" class="hd-room-chip" data-filter="pan" aria-pressed="false">PAN (Optional)</button>
        <div class="hd-room-meal-wrap" id="hdRoomMealWrap">
          <button type="button" class="hd-room-chip hd-room-meal-trigger" id="hdRoomMealTrigger" aria-haspopup="true" aria-expanded="false">
            Meal Plans <span class="hd-room-meal-count" id="hdRoomMealCount" hidden></span>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
          </button>
          <div class="hd-room-meal-menu" id="hdRoomMealMenu" hidden>
            @foreach($roomMealPlans as $plan => $planCount)
              <label class="hd-room-meal-opt">
                <input type="checkbox" value="{{ Str::slug($plan) }}">
                <span>{{ $plan }}</span>
                <span class="hd-room-meal-opt-count">({{ $planCount }})</span>
              </label>
            @endforeach
          </div>
        </div>
        <button type="button" class="hd-room-clear" id="hdRoomClear" hidden>Clear all</button>
      </div>
    </div>
    <div class="hd-room-empty" id="hdRoomEmpty" hidden>
      No room options match these filters. <button type="button" class="hd-room-clear" data-clear>Clear all filters</button>
    </div>
    {{-- No price timer or "prices may have changed" popup: an expired pricing session is refreshed when a room is picked (HotelBookingController::reviewRoom). --}}
    <div class="hd-room-list">
      @php
        // Cards by room, duplicate offers merged, cheapest first: see RoomOptionGroups.
        $roomEntries = $roomGroups['entries'];
        $nights = max(1, \Illuminate\Support\Carbon::parse($checkIn)->diffInDays(\Illuminate\Support\Carbon::parse($checkOut)));
        // Rooms without a photo yet may still get one: unless this hotel's
        // rooms were already read from TripJack today, the page asks for
        // them right after it opens (HotelController::roomPhotos) and swaps
        // them in, so the first guest sees them too.
        $photosMayArrive = ! \Illuminate\Support\Facades\Cache::has(\App\Http\Controllers\HotelController::roomRefreshKey($hotel));
      @endphp

      @foreach($roomEntries as $entry)
        @if($entry['combo'])
          @include('partials.hotel-room-combo', ['option' => $entry['combo'], 'comboExtras' => $entry['comboExtras'], 'comboKey' => $loop->index])
          @continue
        @endif
        @php
          $roomName = $entry['name'];
          $options = $entry['options'];
          // Match this live rate-option group back to its synced local room type
          // (which carries the real TripJack room photo). The live Pricing API and
          // the static Content API are two separate TripJack endpoints, so we
          // first try the reliable join — TripJack's own room id, present as
          // roomInfo[].id on the option and stored as tripjack_room_code on sync
          // — and only fall back to fuzzy name matching when no option in this
          // group carries an id we've synced (e.g. a newly-added rate TripJack
          // hasn't surfaced via static content yet).
          $localRoom = null;
          // TripJack's room ids of this card ("0" is no id).
          $optionRoomCodes = $options->flatMap(fn($opt) => collect($opt['roomInfo'] ?? [])->pluck('id'))->map(fn ($c) => trim((string) $c))->reject(fn ($c) => $c === '' || $c === '0')->unique()->values();
          if ($hotel->roomTypes) {
              // Rooms TripJack no longer lists can't lend their old photos.
              $activeRooms = $hotel->roomTypes->where('is_active', true);
              // Same name only (case and punctuation aside). A "contains"
              // match gave one "Standard" photo to every room with
              // "standard" in its name.
              $plainName = fn ($n) => trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower((string) $n)));
              if ($optionRoomCodes->isNotEmpty()) {
                  // TripJack's room id decides, as on TripJack's own site: the
                  // live name often differs from the catalogue's ("Room
                  // Assigned On Arrival" is "Run Of House"). If that room has
                  // no photo, it has none - no guessing by name. When the card
                  // has several ids, the one with a photo comes first.
                  $idMatches = $activeRooms->filter(fn($rt) => $optionRoomCodes->contains((string) $rt->tripjack_room_code));
                  $localRoom = $idMatches->first(fn ($rt) => ! empty($rt->image_path)) ?? $idMatches->first();
              } else {
                  // Only when exactly one room has this name: then it can
                  // only be this room. Several same-named rooms are different
                  // rooms, and borrowing one's photo would be a guess.
                  $sameName = $activeRooms->filter(fn ($rt) => $plainName($rt->name) === $plainName($roomName));
                  if ($sameName->count() === 1) {
                      $localRoom = $sameName->first();
                  }
              }
          }
          $roomImage = match(true) {
              ! empty($localRoom?->image_path) && Str::startsWith($localRoom->image_path, ['http://', 'https://']) => $localRoom->image_path,
              ! empty($localRoom?->image_path) => Storage::disk('public')->url($localRoom->image_path),
              // No photo of this room: say so, rather than show another room
              // or the building as if it were this room.
              default => '/assets/images/room-photo-unavailable.svg',
          };
          // More rate-option cards in a room group means less vertical room per
          // card, so show fewer inclusion pills per card as the card count grows.
          $incLimit = match(true) {
              $entry['sets']->count() <= 1 => 6,
              $entry['sets']->count() == 2 => 4,
              default => 3,
          };

          // TripJack's static content sync stores every room photo (not just the
          // hero) on `images`, but this card only ever rendered $roomImage — throw
          // away the rest. Build the full gallery here so guests can flip through
          // it, same as the raw TripJack test portal does.
          $roomGallery = collect();
          if ($localRoom) {
              if (! empty($localRoom->image_path)) $roomGallery->push($localRoom->image_path);
              foreach ($localRoom->all_images as $img) $roomGallery->push($img);
          }
          $roomGallery = $roomGallery->unique()->values();
          $toAbsoluteUrl = fn($img) => Str::startsWith($img, ['http://', 'https://']) ? $img : Storage::disk('public')->url($img);

          // Some properties never got room-level photos from TripJack at all —
          // neither the static Content API nor the live Pricing API return any
          // for them (verified directly against TripJack's own responses, not
          // assumed). Rather than a single repeated photo, give guests a real
          // multi-photo gallery of the actual property (hotel's own synced
          // photos) so the room card still behaves like a gallery, never a
          // stock/unrelated image.
          $roomGalleryUrls = match(true) {
              $roomGallery->isNotEmpty() => $roomGallery->map($toAbsoluteUrl)->values(),
              default => collect([$roomImage]),
          };
        @endphp

        @php
          // As on TripJack's site: size, beds, view, then "Fits max. N" from
          // TripJack's total. What TripJack doesn't tell (or gets wrong: 250
          // guests) gets no badge, rather than our guess.
          $roomGuests = $localRoom?->guest_limit;
          $roomBed = $localRoom?->bed_label;
          $roomView = $localRoom?->view_label ?? \App\Models\RoomType::viewFromName($roomName);
        @endphp
        <div class="hd-room-group-card" data-room-title="{{ $roomName }}" data-room-image="{{ $roomImage }}" data-room-images="{{ $roomGalleryUrls->toJson() }}" data-room-bed="{{ $roomBed ?? '' }}" data-room-size="{{ $localRoom->room_size ?? '' }}" data-room-guests="{{ $roomGuests ?? '' }}" style="background: var(--dark-2); border: 1px solid rgba(255,255,255,0.08); border-radius: 16px; overflow: hidden; margin-bottom: 24px;">
          <div class="hd-room-group-row">

            <!-- Left Column: Room Info -->
            <div style="width: 100%; max-width: 320px; border-right: 1px solid rgba(255,255,255,0.08); padding: 20px;">
              @php
                // No photo yet, but the room has a TripJack id: the page asks for it after opening.
                $photoPending = $photosMayArrive && empty($localRoom?->image_path) && $optionRoomCodes->isNotEmpty();
                $manyPhotos = $roomGalleryUrls->count() > 1;
              @endphp
              <div class="hd-room-card-gallery{{ $photoPending ? ' hd-room-photo-pending' : '' }}" data-images="{{ $roomGalleryUrls->toJson() }}" data-index="0" data-room-codes="{{ $optionRoomCodes->implode(',') }}" style="border-radius: 12px; overflow: hidden; height: 180px; margin-bottom: 16px; position: relative;">
                <img class="hd-room-card-gallery-img" src="{{ $roomGalleryUrls->first() }}" alt="{{ $roomName }}" loading="lazy" decoding="async" style="width: 100%; height: 100%; object-fit: cover;">
                @if($manyPhotos || $photoPending)
                  <button type="button" class="hd-room-card-gallery-btn hd-room-card-gallery-prev" aria-label="Previous photo" @if(! $manyPhotos) hidden @endif>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M15 18l-6-6 6-6"/></svg>
                  </button>
                  <button type="button" class="hd-room-card-gallery-btn hd-room-card-gallery-next" aria-label="Next photo" @if(! $manyPhotos) hidden @endif>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M9 18l6-6-6-6"/></svg>
                  </button>
                  <span class="hd-room-card-gallery-count" @if(! $manyPhotos) hidden @endif>1 / {{ $roomGalleryUrls->count() }}</span>
                @endif
              </div>
              <div class="hd-room-specs" style="display: flex; flex-wrap: wrap; gap: 10px;">
                @if($localRoom && $localRoom->room_size)
                <span class="hd-room-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4z M4 9h16 M9 4v16"/></svg>{{ $localRoom->room_size }}</span>
                @endif
                @if($roomBed)
                <span class="hd-room-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 4v16M22 4v16M2 8h20M6 4v4M18 4v4"/></svg>{{ $roomBed }}</span>
                @endif
                @if($roomView)
                <span class="hd-room-badge hd-room-view"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 12h18M12 3v18"/></svg>{{ $roomView }}</span>
                @endif
                @if($roomGuests)
                <span class="hd-room-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z"/></svg>Fits max. {{ $roomGuests }} {{ Str::plural('guest', $roomGuests) }}</span>
                @endif
              </div>
              @if($localRoom && $localRoom->description)
              <div style="font-family: 'Jost', sans-serif; font-size: 12px; color: var(--white-60); margin-top: 14px; line-height: 1.5; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;">
                {!! strip_tags($localRoom->description) !!}
              </div>
              @endif
              @if(!empty($localRoom?->display_inclusions) && count($localRoom->display_inclusions) > 0)
              <div class="hd-room-inc" style="margin-top: 12px;">
                @foreach($localRoom->display_inclusions as $incIndex => $inc)
                  <span class="{{ $incIndex >= 4 ? 'hd-inc-hidden' : '' }}"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg> {{ $inc }}</span>
                @endforeach
              </div>
              @if(count($localRoom->display_inclusions) > 4)
                <button type="button" class="hd-inc-readmore-btn">Read more</button>
              @endif
              @endif
            </div>

            <!-- Right Columns: Options List -->
            <div style="flex: 1; display: flex; flex-direction: column; justify-content: center; gap: 14px; padding: 20px; align-self: stretch;">
              @foreach($entry['sets'] as $setIndex => $set)
                @php
                  $rowKey = $loop->parent->index.'_'.$setIndex;
                  $moreId = 'hdMore_'.$rowKey;
                @endphp
                @include('partials.hotel-rate-row', ['option' => $set->first(), 'rowKey' => $rowKey, 'extra' => false, 'moreCount' => $set->count() - 1, 'moreId' => $moreId])
                @if($set->count() > 1)
                <div class="hd-rate-more-list" id="{{ $moreId }}" hidden>
                  @foreach($set->slice(1)->values() as $extraIndex => $extraOption)
                    @include('partials.hotel-rate-row', ['option' => $extraOption, 'rowKey' => $rowKey.'_'.$extraIndex, 'extra' => true, 'moreCount' => 0, 'moreId' => null])
                  @endforeach
                </div>
                @endif
              @endforeach
            </div>
          </div>
        </div>
      @endforeach
    </div>
    @elseif(!empty($pricingError))
    <div style="padding:20px 22px; background:rgba(201,168,76,0.06); border:1px solid var(--gold-dim); border-radius:14px; font-family:'Jost',sans-serif; font-size:13.5px; color:var(--white-60); line-height:1.6;">
      {{ $pricingError }}
    </div>
    @elseif(!empty($checkIn) && !empty($checkOut))
    <div style="padding:20px 22px; background:rgba(201,168,76,0.06); border:1px solid var(--gold-dim); border-radius:14px; font-family:'Jost',sans-serif; font-size:13.5px; color:var(--white-60); line-height:1.6;">
      No rooms are available for this hotel on {{ $checkIn }} – {{ $checkOut }}.
      <a href="{{ route('hotels', array_filter(['destination' => $destination, 'check_in' => $checkIn, 'check_out' => $checkOut])) }}" style="color:var(--gold);">Try different dates</a>, or send us an enquiry and we'll check alternatives for you.
    </div>
    @else
    <div style="padding:20px 22px; background:rgba(201,168,76,0.06); border:1px solid var(--gold-dim); border-radius:14px; font-family:'Jost',sans-serif; font-size:13.5px; color:var(--white-60); line-height:1.6;">
      <a href="{{ route('hotels', ['destination' => $destination]) }}" style="color:var(--gold);">Search dates for {{ $destination }}</a> to see available rooms, meal plans and live prices for this hotel.
    </div>
    @endif
