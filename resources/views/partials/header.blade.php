<header role="banner">
    <div class="container">
        <div class="header-inner">

            <!-- Logo -->
            <div class="logo">
                <a href="{{ url('/') }}" aria-label="TYT Luxe — Go to homepage">
                    <img src="{{ asset('assets/images/tyt-logo.webp') }}" alt="Take Your Trip — TYT Luxe logo" width="140" height="48">
                </a>
            </div>

            <!-- Navigation -->
            <nav class="nav-menu" aria-label="Main navigation">
                <div class="mobile-menu-header">
                    <img src="{{ asset('assets/images/tyt-logo.webp') }}" alt="Take Your Trip — TYT Luxe logo" width="120" height="40">
                    <button class="menu-close" aria-label="Close navigation menu">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <ul role="list">
                    <li><a href="{{ url('/') }}" class="{{ request()->is('/') ? 'active' : '' }}" {{ request()->is('/') ? 'aria-current=page' : '' }}>Home</a></li>
                    <li><a href="{{ url('/about') }}" class="{{ request()->is('about') ? 'active' : '' }}" {{ request()->is('about') ? 'aria-current=page' : '' }}>About Us</a></li>
                    <li><a href="{{ url('/hotels') }}" class="{{ request()->is('hotels') ? 'active' : '' }}" {{ request()->is('hotels') ? 'aria-current=page' : '' }}>Hotels</a></li>
                    <li><a href="{{ url('/flights') }}" class="{{ request()->is('flights') ? 'active' : '' }}" {{ request()->is('flights') ? 'aria-current=page' : '' }}>Flights</a></li>
                    @if(\App\Support\CabSettings::pageVisible())
                    <li><a href="{{ url('/cabs') }}" class="{{ request()->is('cabs*') ? 'active' : '' }}" {{ request()->is('cabs*') ? 'aria-current=page' : '' }}>Cabs</a></li>
                    @endif
                    @if(\App\Support\InsuranceSettings::pageVisible())
                    <li><a href="{{ url('/travel-insurance') }}" class="{{ request()->is('travel-insurance*') ? 'active' : '' }}" {{ request()->is('travel-insurance*') ? 'aria-current=page' : '' }}>Insurance</a></li>
                    @endif
                    <li><a href="{{ url('/cruises') }}" class="{{ request()->is('cruises') ? 'active' : '' }}" {{ request()->is('cruises') ? 'aria-current=page' : '' }}>Cruises</a></li>
                    <li class="nav-has-dropdown {{ request()->is('packages') ? 'nav-dropdown-active' : '' }}">
                        <a href="{{ url('/packages') }}" class="{{ request()->is('packages') ? 'active' : '' }}" {{ request()->is('packages') ? 'aria-current=page' : '' }} aria-haspopup="true" aria-expanded="false">
                            Packages <i class="fa-solid fa-chevron-down nav-arrow" aria-hidden="true"></i>
                        </a>
                        <ul class="nav-dropdown-menu" role="list">
                            <li>
                                <a href="{{ url('/packages') }}?tab=domestic" onclick="setPackageTab('domestic')">
                                    <span class="nav-dd-icon"><i class="fa-solid fa-map-location-dot" aria-hidden="true"></i></span>
                                    <span class="nav-dd-text">
                                        <strong>Domestic</strong>
                                        <small>Explore India</small>
                                    </span>
                                </a>
                            </li>
                            <li>
                                <a href="{{ url('/packages') }}?tab=international" onclick="setPackageTab('international')">
                                    <span class="nav-dd-icon"><i class="fa-solid fa-earth-americas" aria-hidden="true"></i></span>
                                    <span class="nav-dd-text">
                                        <strong>International</strong>
                                        <small>World Destinations</small>
                                    </span>
                                </a>
                            </li>
                            <li>
                                <a href="{{ url('/packages') }}?tab=spiritual" onclick="setPackageTab('spiritual')">
                                    <span class="nav-dd-icon"><i class="fa-solid fa-om" aria-hidden="true"></i></span>
                                    <span class="nav-dd-text">
                                        <strong>Spiritual</strong>
                                        <small>Pilgrimage & Retreats</small>
                                    </span>
                                </a>
                            </li>
                        </ul>
                    </li>

                    @if(\App\Models\Setting::get('offers_page.is_visible', '1') === '1')
                        <li><a href="{{ url('/offers') }}" class="{{ request()->is('offers') ? 'active' : '' }}" {{ request()->is('offers') ? 'aria-current=page' : '' }}>Offers</a></li>
                    @endif
                    <li><a href="{{ url('/contact') }}" class="{{ request()->is('contact') ? 'active' : '' }}" {{ request()->is('contact') ? 'aria-current=page' : '' }}>Contact Us</a></li>
                    <li class="mobile-only-wishlist-item">
                        <a href="{{ route('wishlist') }}" class="{{ request()->is('wishlist*') ? 'active' : '' }}" {{ request()->is('wishlist*') ? 'aria-current=page' : '' }}>
                            <i class="fa-solid fa-heart" style="color: var(--primary); margin-right: 8px;"></i> Saved Stays (<span class="mobile-wishlist-count">0</span>)
                        </a>
                    </li>
                </ul>
            </nav>

            <!-- Header Buttons -->
            <div class="header-contact">

                @auth
                    <div class="header-dropdown">
                        <button
                            class="header-cta"
                            onclick="toggleProfileDropdown(event)"
                            aria-label="Open profile menu"
                            aria-haspopup="true"
                            aria-expanded="false"
                            aria-controls="profileDropdown"
                            style="background: transparent; border: 1px solid var(--primary); color: var(--primary); cursor: pointer; padding: 10px 14px;"
                        >
                            <i class="fa-solid fa-user" aria-hidden="true"></i>
                        </button>
                        <div class="header-dropdown-menu" id="profileDropdown" role="menu">
                            <a href="{{ route('profile.edit') }}" role="menuitem"><i class="fa-solid fa-user" aria-hidden="true"></i> Profile</a>
                            <a href="{{ route('wishlist') }}" role="menuitem" class="profile-dd-wishlist-item">
                                <span><i class="fa-solid fa-heart" style="color: var(--primary); margin-right: 8px;" aria-hidden="true"></i> Wishlist</span>
                                <span class="profile-dd-badge tyt-wishlist-count">0</span>
                            </a>
                            <a href="{{ route('history') }}" role="menuitem"><i class="fa-solid fa-suitcase" aria-hidden="true"></i> Booking History</a>
                            <form method="POST" action="{{ route('logout') }}" style="margin: 0;">
                                @csrf
                                <button type="submit" role="menuitem"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Logout</button>
                            </form>
                        </div>
                    </div>
                @else
                    <a
                        class="header-cta"
                        style="border: 1px solid rgba(255,255,255,0.25); color: var(--text-light); padding: 10px 16px;"
                        href="{{ route('login') }}"
                        aria-label="Login or Sign Up"
                    >
                        <i class="fa-solid fa-user" aria-hidden="true"></i>
                        <span class="hidden-mobile">Login</span>
                    </a>
                @endauth

                <button
                    class="mobile-toggle"
                    aria-label="Open navigation menu"
                    aria-expanded="false"
                    aria-controls="nav-menu"
                >
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>

            </div>

        </div>
    </div>
</header>

@pageScript('partials/header')

@pageStyle('partials/header')