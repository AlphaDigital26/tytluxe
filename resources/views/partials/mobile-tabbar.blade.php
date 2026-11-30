{{--
  Phone-only bottom tab bar, so the site feels like an app (chosen design:
  "Option 1 – Bottom tab bar"). Hidden on computers, and on booking steps
  (flight results, guest details, payment, checkout) so those screens keep
  their full height and their own buttons.
--}}
@php
  $tabbarHidden = request()->is(
      'flights/search', 'flights/review*', 'hotels/*/review', 'packages/*/book',
      'booking/*/pay', 'booking/*/package/balance', 'booking/*/flight/*', 'booking/*/cancel'
  );
  $tabs = [
      ['label' => 'Home',     'url' => route('home'),     'icon' => 'fa-house',         'active' => request()->is('/')],
      ['label' => 'Hotels',   'url' => route('hotels'),   'icon' => 'fa-hotel',         'active' => request()->is('hotels*')],
      ['label' => 'Flights',  'url' => route('flights'),  'icon' => 'fa-plane',         'active' => request()->is('flights*')],
      ['label' => 'Packages', 'url' => route('packages'), 'icon' => 'fa-suitcase-rolling', 'active' => request()->is('packages*')],
      ['label' => 'My Trips', 'url' => auth()->check() ? route('history') : route('login'), 'icon' => 'fa-user', 'active' => request()->is('history', 'profile*', 'booking/*', 'wishlist')],
  ];
@endphp
@unless($tabbarHidden)
<nav class="tyt-tabbar" aria-label="Main">
  @foreach($tabs as $tab)
    <a href="{{ $tab['url'] }}" class="tyt-tab{{ $tab['active'] ? ' is-active' : '' }}" @if($tab['active']) aria-current="page" @endif>
      <i class="fa-solid {{ $tab['icon'] }}" aria-hidden="true"></i>
      <span>{{ $tab['label'] }}</span>
    </a>
  @endforeach
</nav>
@pageStyle('partials/mobile-tabbar')
@endunless
