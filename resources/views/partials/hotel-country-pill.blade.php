{{--
  "More Options" pill with a searchable country list, for the hotel search
  bar (Nationality, Country of Residence). Submits as a hidden input.
  Expects: $pillId, $name, $label, $value, $nationalities (countryId/countryName).
--}}
@php
  $selectedName = collect($nationalities ?? [])->first(fn ($n) => (string) $n['countryId'] === (string) $value)['countryName'] ?? 'India';
@endphp
@once
<style>
  .htl-cc-wrap .htl-mo-dropdown { min-width: 240px; padding: 8px; }
  .htl-cc-search {
    width: 100%; box-sizing: border-box; background: #111; color: #fff; border: 1px solid rgba(201,168,76,0.3);
    border-radius: 8px; padding: 8px 10px; margin-bottom: 6px; font-family: 'Jost', sans-serif; font-size: 13px; outline: none;
  }
  .htl-cc-search:focus { border-color: var(--gold); }
  .htl-cc-list { max-height: 260px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px; }
  .htl-cc-empty { padding: 8px 12px; color: rgba(255,255,255,0.5); font-family: 'Jost', sans-serif; font-size: 13px; }
</style>
@endonce
<div class="htl-mo-dropdown-wrap htl-cc-wrap" id="{{ $pillId }}">
  <button type="button" class="htl-mo-pill htl-cc-trigger" aria-haspopup="listbox" aria-expanded="false">
    <span class="htl-mo-pill-tag">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
      {{ $label }}:
    </span>
    <span class="htl-mo-current-val htl-cc-current">{{ $selectedName }}</span>
    <svg class="htl-mo-chevron" viewBox="0 0 12 12"><path fill="currentColor" d="M6 8L1 3h10z"/></svg>
  </button>

  <input type="hidden" name="{{ $name }}" class="htl-cc-input" id="{{ $pillId }}Input" value="{{ $value }}">

  <div class="htl-mo-dropdown" role="listbox" aria-label="{{ $label }}" onclick="event.stopPropagation()">
    <input type="text" class="htl-cc-search" placeholder="Search country" autocomplete="off" aria-label="Search {{ $label }}">
    <div class="htl-cc-list">
      @foreach($nationalities ?? [] as $n)
        <div class="htl-cc-opt {{ (string) $n['countryId'] === (string) $value ? 'selected' : '' }}"
             data-value="{{ $n['countryId'] }}" data-name="{{ $n['countryName'] }}" role="option">
          <span>{{ $n['countryName'] }}</span>
        </div>
      @endforeach
      <div class="htl-cc-empty" hidden>No countries found</div>
    </div>
  </div>
</div>
@once
<style>
  .htl-cc-opt { padding: 8px 12px; border-radius: 8px; color: #fff; font-family: 'Jost', sans-serif; font-size: 13px; cursor: pointer; }
  .htl-cc-opt:hover { background: rgba(201,168,76,0.12); color: var(--gold-light); }
  .htl-cc-opt.selected { background: rgba(201,168,76,0.16); color: var(--gold-light); font-weight: 600; }
</style>
@pageScript('partials/hotel-country-pill')
@endonce
