@extends('layouts.frontend')

@section('meta_title', 'My Profile | TYT Luxe')

@push('styles')
@pageStyle('profile/edit')
@endpush

@section('content')

<!-- Profile Hero Section -->
<section class="profile-hero" style="background-image: linear-gradient(to bottom, rgba(0,0,0,0.4), rgba(0,0,0,1)), url('{{ asset('assets/images/Carousel.webp') }}');">
    <div class="profile-hero-inner">
        <div class="profile-avatar-container">
            <img src="https://ui-avatars.com/api/?name={{ urlencode(auth()->user()->name) }}&color=c9a84c&background=111&size=120" alt="{{ auth()->user()->name }}" class="profile-avatar">
        </div>
        <h1 class="profile-name">{{ auth()->user()->name }}</h1>
        <div class="profile-badge" style="display: flex; flex-direction: column; gap: 8px; align-items: center; justify-content: center; font-size: 15px; letter-spacing: 0.5px; border: none; background: transparent; padding: 0; box-shadow: none;">
            <div style="display: flex; align-items: center; gap: 8px; color: #fff;">
                <i class="fa-solid fa-phone" style="font-size: 16px;"></i> 
                @if(auth()->user()->phone)
                    {{ auth()->user()->phone }}
                @else
                    <a href="#contact-details-section" onclick="switchTab('personal'); setTimeout(() => { document.getElementById('phone-input-row').classList.remove('pf-hidden'); document.getElementById('profilePhoneNumberAdd').focus(); }, 100);" style="color: var(--primary); text-decoration: underline; text-underline-offset: 4px; cursor: pointer;">Add Mobile Number</a>
                @endif
            </div>
            <div style="display: flex; align-items: center; gap: 8px; color: #fff; text-transform: lowercase;">
                <i class="fa-regular fa-envelope" style="font-size: 16px;"></i> {{ auth()->user()->email }}
            </div>
        </div>
    </div>
</section>

<!-- Profile Content Section -->
<section class="profile-content-section">
    <div class="profile-dashboard">
        
        <!-- SIDEBAR -->
        <div class="profile-sidebar">
            <button class="profile-tab-btn active" onclick="switchTab('personal')"><i class="fa-regular fa-user"></i> Personal Info</button>
            <button class="profile-tab-btn" onclick="switchTab('wishlist')" id="profileWishlistTabBtn">
                <i class="fa-solid fa-heart" style="color: var(--primary);"></i>
                <span style="flex: 1; text-align: left;">Wishlist</span>
                <span class="profile-sidebar-wishlist-badge tyt-wishlist-count">0</span>
            </button>
            <button class="profile-tab-btn" onclick="switchTab('travellers')"><i class="fa-solid fa-users"></i> Co-Travellers</button>
            <button class="profile-tab-btn" onclick="switchTab('preferences')"><i class="fa-solid fa-sliders"></i> Preferences</button>
            <button class="profile-tab-btn" onclick="switchTab('notifications')"><i class="fa-regular fa-bell"></i> Notifications</button>
            <button class="profile-tab-btn" onclick="switchTab('security')"><i class="fa-solid fa-shield-halved"></i> Security</button>
            <button class="profile-tab-btn" onclick="switchTab('privacy')"><i class="fa-solid fa-lock"></i> Privacy & Account</button>
        </div>

        <!-- CONTENT -->
        <div class="profile-content">
            
            @if(session('email_notice'))
                <div class="alert-success">{{ session('email_notice') }}</div>
            @elseif(session('status'))
                <div class="alert-success">Successfully updated!</div>
            @endif
            @if($errors->any())
                <div class="alert-error">There were some errors with your submission. Please check the fields below.</div>
            @endif

            <!-- PERSONAL INFO -->
            <div id="tab-personal" class="profile-tab-pane active">
                <h2 class="tab-title">My Profile</h2>

                <form method="POST" action="{{ route('profile.update') }}" id="profile-main-form">
                    @csrf @method('patch')

                    {{-- ─── GENERAL INFORMATION ─── --}}
                    <div class="profile-section-card">
                        <div class="profile-section-header">
                            <i class="fa-regular fa-id-card"></i>
                            <div>
                                <h3 class="profile-section-title">General Information</h3>
                                <p class="profile-section-sub">Manage your name, date of birth and other general details.</p>
                            </div>
                        </div>

                        <div class="profile-fields-grid">

                            {{-- Row 1: Full Name --}}
                            <div class="pf-field pf-col-full">
                                <label class="pf-label">Full Name (As per Govt. ID)</label>
                                <input type="text" name="name" class="pf-input" placeholder="First & Last Name as per Aadhaar or Passport"
                                    value="{{ old('name', auth()->user()->name) }}" required>
                                @error('name') <span class="pf-error">{{ $message }}</span> @enderror
                            </div>

                            {{-- Row 2: Gender | Date of Birth | Nationality --}}
                            <div class="pf-field">
                                <label class="pf-label">Gender</label>  
                                <select name="gender" aria-label="Gender" class="pf-input pf-select">
                                    <option value="">Select Gender</option>
                                    <option value="Male"   {{ old('gender', auth()->user()->gender) == 'Male'   ? 'selected' : '' }}>Male</option>
                                    <option value="Female" {{ old('gender', auth()->user()->gender) == 'Female' ? 'selected' : '' }}>Female</option>
                                    <option value="Other"  {{ old('gender', auth()->user()->gender) == 'Other'  ? 'selected' : '' }}>Other</option>
                                </select>
                                @error('gender') <span class="pf-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="pf-field">
                                <label class="pf-label">Date of Birth</label>
                                <input type="date" name="dob" aria-label="Date of birth" class="pf-input"
                                    value="{{ old('dob', auth()->user()->dob ? auth()->user()->dob->format('Y-m-d') : '') }}">
                                @error('dob') <span class="pf-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="pf-field">
                                <label class="pf-label">Nationality</label>
                                <select name="nationality" aria-label="Nationality" class="pf-input pf-select">
                                    <option value="">Select Nationality</option>
                                    @php
                                        $countries = ['Indian','American','British','Australian','Canadian','French','German','Japanese','Chinese','Singaporean','Emirati','South African','Brazilian','Mexican','Italian','Spanish','Russian','Korean','Dutch','Swedish','Swiss','Norwegian','Danish','Finnish','Belgian','Austrian','Portuguese','Greek','Polish','Czech','Hungarian','Romanian','Turkish','Egyptian','Kenyan','Nigerian','Ghanaian','Bangladeshi','Pakistani','Sri Lankan','Nepali','Bhutanese','Maldivian','Thai','Malaysian','Indonesian','Filipino','Vietnamese','Burmese','Cambodian','Laotian'];
                                        $userNat = old('nationality', auth()->user()->nationality);
                                    @endphp
                                    @foreach($countries as $country)
                                        <option value="{{ $country }}" {{ $userNat == $country ? 'selected' : '' }}>{{ $country }}</option>
                                    @endforeach
                                </select>
                                @error('nationality') <span class="pf-error">{{ $message }}</span> @enderror
                            </div>

                            {{-- Row 3: Marital Status | Anniversary --}}
                            <div class="pf-field">
                                <label class="pf-label">Marital Status</label>
                                <select name="marital_status" aria-label="Marital status" class="pf-input pf-select" id="marital-status-select">
                                    <option value="">Select Marital Status</option>
                                    <option value="Single"   {{ old('marital_status', auth()->user()->marital_status) == 'Single'   ? 'selected' : '' }}>Single</option>
                                    <option value="Married"  {{ old('marital_status', auth()->user()->marital_status) == 'Married'  ? 'selected' : '' }}>Married</option></select>
                                @error('marital_status') <span class="pf-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="pf-field" id="anniversary-field" style="{{ old('marital_status', auth()->user()->marital_status) == 'Married' ? '' : 'opacity:0.4; pointer-events:none;' }}">
                                <label class="pf-label">Anniversary</label>
                                <input type="date" name="anniversary" aria-label="Anniversary" class="pf-input"
                                    value="{{ old('anniversary', auth()->user()->anniversary ? auth()->user()->anniversary->format('Y-m-d') : '') }}">
                                @error('anniversary') <span class="pf-error">{{ $message }}</span> @enderror
                            </div>

                            {{-- City and State moved to Address Details --}}

                        </div>{{-- .profile-fields-grid --}}
                    </div>{{-- .profile-section-card --}}

                    {{-- ─── CONTACT DETAILS ─── --}}
                    <div class="profile-section-card" id="contact-details-section" style="margin-top: 30px;">
                        <div class="profile-section-header">
                            <i class="fa-regular fa-address-book"></i>
                            <div>
                                <h3 class="profile-section-title">Contact Details</h3>
                                <p class="profile-section-sub">Add contact information to receive booking details &amp; other alerts.</p>
                            </div>
                        </div>

                        <div class="profile-fields-grid">

                            {{-- Mobile Number --}}
                            <div class="pf-field pf-field--contact">
                                <label class="pf-label">Mobile Number</label>
                                @if(auth()->user()->phone)
                                    <div class="pf-contact-verified">
                                        <span class="pf-contact-value">
                                            <i class="fa-solid fa-phone" style="margin-right:8px; color:var(--primary);"></i>
                                            {{ auth()->user()->phone }}
                                        </span>
                                    </div>
                                    <input type="hidden" name="phone" id="profilePhoneHiddenEdit" value="{{ auth()->user()->phone }}">
                                    <button type="button" class="pf-add-link" onclick="document.getElementById('phone-edit-row').classList.toggle('pf-hidden')">
                                        <i class="fa-solid fa-pen-to-square"></i> Change Number
                                    </button>
                                    <div id="phone-edit-row" class="pf-hidden" style="margin-top:10px;">
                                        <div style="display: flex;">
                                            <select id="profilePhoneCodeEdit" class="pf-input pf-select" style="width: 140px; border-right: none; border-radius: 4px 0 0 4px; padding: 15px;" onchange="mergePhone('Edit')">
                                                <option value="+91" selected>+91 (India)</option>
                                                <option value="+1">+1 (USA/Canada)</option>
                                                <option value="+44">+44 (UK)</option>
                                                <option value="+61">+61 (Australia)</option>
                                                <option value="+971">+971 (UAE)</option>
                                            </select>
                                            <input type="text" id="profilePhoneNumberEdit" class="pf-input" placeholder="Mobile Number" style="border-radius: 0 4px 4px 0; flex: 1; border-left: 1px solid #333; padding-left: 15px;" oninput="mergePhone('Edit')">
                                        </div>
                                        @error('phone') <span class="pf-error">{{ $message }}</span> @enderror
                                    </div>
                                @else
                                    <input type="hidden" name="phone" id="profilePhoneHiddenAdd" value="">
                                    <button type="button" class="pf-add-link" onclick="document.getElementById('phone-input-row').classList.toggle('pf-hidden')">
                                        <i class="fa-solid fa-plus"></i> Add Mobile Number
                                    </button>
                                    <div id="phone-input-row" class="pf-hidden" style="margin-top:10px;">
                                        <div style="display: flex;">
                                            <select id="profilePhoneCodeAdd" class="pf-input pf-select" style="width: 140px; border-right: none; border-radius: 4px 0 0 4px; padding: 15px;" onchange="mergePhone('Add')">
                                                <option value="+91" selected>+91 (India)</option>
                                                <option value="+1">+1 (USA/Canada)</option>
                                                <option value="+44">+44 (UK)</option>
                                                <option value="+61">+61 (Australia)</option>
                                                <option value="+971">+971 (UAE)</option>
                                            </select>
                                            <input type="text" id="profilePhoneNumberAdd" class="pf-input" placeholder="Mobile Number" style="border-radius: 0 4px 4px 0; flex: 1; border-left: 1px solid #333; padding-left: 15px;" oninput="mergePhone('Add')">
                                        </div>
                                        @error('phone') <span class="pf-error">{{ $message }}</span> @enderror
                                    </div>
                                @endif
                            </div>

                            {{-- Email ID --}}
                            <div class="pf-field pf-field--contact">
                                <label class="pf-label">Email ID</label>
                                <div class="pf-contact-verified">
                                    <span class="pf-contact-value">
                                        <i class="fa-regular fa-envelope" style="margin-right:8px; color:var(--primary);"></i>
                                        {{ auth()->user()->email }}
                                    </span>
                                </div>
                                <input type="hidden" name="email" value="{{ auth()->user()->email }}">
                                <button type="button" class="pf-add-link" onclick="document.getElementById('email-edit-row').classList.toggle('pf-hidden')">
                                    <i class="fa-solid fa-pen-to-square"></i> Change Email
                                </button>
                                <div id="email-edit-row" class="{{ $errors->has('email') ? '' : 'pf-hidden' }}" style="margin-top:10px;">
                                    <p style="font-size:12px; color:#888; margin:0 0 6px;">We'll send a 6-digit code to the new address. Your email changes only after you enter it.</p>
                                    <input type="email" name="email" class="pf-input" placeholder="your@email.com"
                                        value="{{ auth()->user()->email }}">
                                    @error('email') <span class="pf-error">{{ $message }}</span> @enderror
                                </div>
                            </div>

                        </div>{{-- .profile-fields-grid --}}
                    </div>{{-- .profile-section-card --}}

                    {{-- ─── DOCUMENTS DETAILS ─── --}}
                    <div class="profile-section-card" style="margin-top: 30px;">
                        <div class="profile-section-header">
                            <i class="fa-regular fa-folder-open"></i>
                            <div>
                                <h3 class="profile-section-title">Documents Details</h3>
                                <p class="profile-section-sub">Manage your travel and identification documents.</p>
                            </div>
                        </div>

                        <div class="profile-fields-grid">
                            <div class="pf-field">
                                <label class="pf-label">PASSPORT NO.</label>
                                <input type="text" name="passport_no" class="pf-input" placeholder="Passport No." value="{{ old('passport_no', auth()->user()->passport_no) }}">
                                @error('passport_no') <span class="pf-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="pf-field">
                                <label class="pf-label">EXPIRY DATE</label>
                                <input type="date" name="passport_expiry" aria-label="Passport expiry date" class="pf-input" value="{{ old('passport_expiry', auth()->user()->passport_expiry ? auth()->user()->passport_expiry->format('Y-m-d') : '') }}">
                                @error('passport_expiry') <span class="pf-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="pf-field">
                                <label class="pf-label">ISSUING COUNTRY</label>
                                <select name="passport_issuing_country" aria-label="Passport issuing country" class="pf-input pf-select">
                                    <option value="">Select Country</option>
                                    @php
                                        $userPPCountry = old('passport_issuing_country', auth()->user()->passport_issuing_country);
                                    @endphp
                                    @foreach($countries as $country)
                                        <option value="{{ $country }}" {{ $userPPCountry == $country ? 'selected' : '' }}>{{ $country }}</option>
                                    @endforeach
                                </select>
                                @error('passport_issuing_country') <span class="pf-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="pf-field pf-col-full" style="margin-top: 15px; border-top: 1px dashed #333; padding-top: 20px;">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 15px;">
                                    <label class="pf-label" style="margin-bottom:0;">GOVT. IDs</label>
                                    <button type="button" class="pf-add-link" onclick="addGovtIdRow()">
                                        <i class="fa-solid fa-plus"></i> ADD ID
                                    </button>
                                </div>
                                <div id="govt-ids-container">
                                    @php
                                        $govtIds = old('govt_ids', auth()->user()->govt_ids ?? []);
                                        if (empty($govtIds)) {
                                            $govtIds = [['type' => '', 'number' => '']];
                                        }
                                    @endphp
                                    @foreach($govtIds as $index => $id)
                                        <div class="govt-id-row" data-index="{{ $index }}" style="display:flex; gap:15px; align-items:flex-end; margin-bottom: 15px;">
                                            <div style="flex:1;">
                                                <select name="govt_ids[{{ $index }}][type]" aria-label="ID type" class="pf-input pf-select govt-id-type" onchange="updateGovtIdValidation(this)">
                                                    <option value="">Select ID Type</option>
                                                    <option value="Aadhaar Card" {{ ($id['type'] ?? '') == 'Aadhaar Card' ? 'selected' : '' }}>Aadhaar Card</option>
                                                    <option value="PAN Card" {{ ($id['type'] ?? '') == 'PAN Card' ? 'selected' : '' }}>PAN Card</option>
                                                    <option value="Driving License" {{ ($id['type'] ?? '') == 'Driving License' ? 'selected' : '' }}>Driving License</option>
                                                </select>
                                                @error("govt_ids.{$index}.type") <span class="pf-error">{{ $message }}</span> @enderror
                                            </div>
                                            <div style="flex:2;">
                                                <input type="text" name="govt_ids[{{ $index }}][number]" class="pf-input govt-id-number" placeholder="ID Number" value="{{ $id['number'] ?? '' }}" oninput="this.value = this.value.toUpperCase()">
                                                @error("govt_ids.{$index}.number") <span class="pf-error">{{ $message }}</span> @enderror
                                            </div>
                                            <button type="button" class="btn btn-sm btn-outline-danger btn-remove-id" style="padding: 6px 12px; border-radius: 4px; background: transparent; border: 1px solid #dc3545; color: #dc3545; display: {{ count($govtIds) > 1 ? 'block' : 'none' }};" onclick="removeGovtIdRow(this)">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            
                            <div class="pf-field pf-field--note pf-col-full">
                                <span style="font-size:12px; color:var(--text-muted);"><strong style="color:#eab308;">NOTE:</strong> Your PAN No. will only be used for international bookings as per RBI Guidelines</span>
                            </div>
                        </div>
                    </div>

                    {{-- ─── ADDRESS DETAILS ─── --}}
                    <div class="profile-section-card" style="margin-top: 30px;">
                        <div class="profile-section-header">
                            <i class="fa-solid fa-map-location-dot"></i>
                            <div>
                                <h3 class="profile-section-title">Address Details</h3>
                                <p class="profile-section-sub">Manage your billing and residential address.</p>
                            </div>
                        </div>

                        <div class="profile-fields-grid">
                            <div class="pf-field pf-col-full">
                                <label class="pf-label">Street Address</label>
                                <input type="text" name="address[street]" class="pf-input" placeholder="Street Address" value="{{ old('address.street', auth()->user()->address['street'] ?? '') }}">
                            </div>
                            <div class="pf-field">
                                <label class="pf-label">Country</label>
                                <input type="text" name="address[country]" class="pf-input" placeholder="Country" value="{{ old('address.country', auth()->user()->address['country'] ?? '') }}">
                            </div>
                            <div class="pf-field">
                                <label class="pf-label">ZIP / Postal Code</label>
                                <input type="text" name="address[pin]" class="pf-input" placeholder="ZIP / Postal Code" value="{{ old('address.pin', auth()->user()->address['pin'] ?? '') }}">
                            </div>
                            <div class="pf-field">
                                <label class="pf-label">City of Residence</label>
                                <input type="text" name="address[city]" class="pf-input" placeholder="City of Residence" value="{{ old('address.city', auth()->user()->address['city'] ?? '') }}">
                            </div>
                            <div class="pf-field">
                                <label class="pf-label">State</label>
                                <select name="address[state]" class="pf-input pf-select">
                                    <option value="">Select State</option>
                                    @php
                                        $states = ['Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chhattisgarh','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal','Andaman and Nicobar Islands','Chandigarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Jammu and Kashmir','Ladakh','Lakshadweep','Puducherry'];
                                        $userState = old('address.state', auth()->user()->address['state'] ?? '');
                                    @endphp
                                    @foreach($states as $state)
                                        <option value="{{ $state }}" {{ $userState == $state ? 'selected' : '' }}>{{ $state }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @if(auth()->user()->address['state'] ?? false)
                            <div class="pf-field pf-field--note pf-col-full">
                                <i class="fa-solid fa-circle-info" style="color:var(--primary); margin-right:6px;"></i>
                                <span style="font-size:12px; color:var(--text-muted);">Required for GST purpose on your tax invoice.</span>
                            </div>
                            @endif
                        </div>
                    </div>

                    <div style="margin-top: 32px; display:flex; justify-content: flex-end;">
                        <button type="submit" class="btn btn-primary pf-save-btn">
                            <i class="fa-solid fa-floppy-disk"></i> Save Changes
                        </button>
                    </div>

                </form>
            </div>

            <!-- WISHLIST -->
            <div id="tab-wishlist" class="profile-tab-pane">
                <div style="display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 16px; margin-bottom: 24px;">
                    <div>
                        <h2 class="tab-title" style="margin-bottom: 6px;">My Wishlist</h2>
                        <p class="tab-subtitle" style="margin-bottom: 0; border-bottom: none; padding-bottom: 0;">
                            Your curated luxury sanctuaries, holiday packages, and flight experiences.
                        </p>
                    </div>
                    <a href="{{ route('wishlist') }}" class="btn-outline-dark" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 22px; border-radius: 100px; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; text-decoration: none; border: 1px solid var(--primary); color: var(--primary); transition: all 0.25s ease;">
                        <span>Open Full Wishlist Page</span>
                        <i class="fa-solid fa-arrow-up-right-from-square" style="font-size: 11px; margin: 0;"></i>
                    </a>
                </div>

                <!-- Category Filters -->
                <div class="pf-wl-tabs">
                    <button type="button" class="pf-wl-tab-btn active" id="pfWlTabHotels" onclick="filterProfileWishlist('hotel', this)">
                        <i class="fa-solid fa-hotel" style="font-size: 11px;"></i> Hotels <span class="pf-wl-tab-badge" id="pfWlCountHotels">0</span>
                    </button>
                    <button type="button" class="pf-wl-tab-btn" id="pfWlTabPackages" onclick="filterProfileWishlist('package', this)">
                        <i class="fa-solid fa-suitcase" style="font-size: 11px;"></i> Packages <span class="pf-wl-tab-badge" id="pfWlCountPackages">0</span>
                    </button>
                    <button type="button" class="pf-wl-tab-btn" id="pfWlTabFlights" onclick="filterProfileWishlist('flight', this)">
                        <i class="fa-solid fa-plane" style="font-size: 11px;"></i> Flights <span class="pf-wl-tab-badge" id="pfWlCountFlights">0</span>
                    </button>
                </div>

                <!-- Grid of saved items -->
                <div class="pf-wl-grid" id="pfWishlistGrid"></div>

                <!-- Empty state -->
                <div class="pf-wl-empty" id="pfWishlistEmpty" style="display: none;">
                    <i class="fa-regular fa-heart"></i>
                    <h3 id="pfWishlistEmptyTitle">No Saved Hotels</h3>
                    <p id="pfWishlistEmptySub">You haven't saved any hotels to your wishlist yet.</p>
                    <a href="{{ route('hotels') }}" class="btn btn-primary" id="pfWishlistEmptyCta" style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 24px; border-radius: 100px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; text-decoration: none;">
                        <span>Discover Hotels</span>
                    </a>
                </div>
            </div>

            <!-- TRAVELLERS -->
            <div id="tab-travellers" class="profile-tab-pane">
                <h2 class="tab-title">Co-Travellers</h2>
                <p class="tab-subtitle">Manage saved co-travellers to quickly fill passenger details during booking.</p>
                
                <button class="btn btn-outline-dark mb-4" onclick="openTravellerModal('new')"><i class="fa-solid fa-plus"></i> Add New Traveller</button>
                
                <div class="mt-4">
                    @forelse(auth()->user()->savedTravellers as $traveller)
                    <div class="traveller-card">
                        <div class="traveller-info">
                            <h4>{{ trim($traveller->first_name . ' ' . $traveller->last_name) }} <span style="font-size:11px; background:#222; padding:2px 8px; border-radius:12px; text-transform:uppercase; margin-left:8px; font-family:'Outfit', sans-serif;">{{ $traveller->relationship ?? 'Co-Traveller' }}</span></h4>
                            <p>DOB: {{ $traveller->dob ? $traveller->dob->format('d M Y') : 'N/A' }} | Passport: {{ $traveller->passport_number ?: 'N/A' }}</p>
                        </div>
                        <div class="traveller-actions">
                            <button onclick="editTraveller({{ $traveller->id }}, {{ json_encode($traveller) }})"><i class="fa-solid fa-pen"></i></button>
                            <form method="POST" action="{{ route('profile.traveller.destroy', $traveller) }}" style="display:inline;" onsubmit="return confirm('Are you sure?');">
                                @csrf @method('delete')
                                <button type="submit"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </div>
                    @empty
                    <p style="color:var(--text-muted); text-align:center; padding: 40px; border: 1px dashed #333; border-radius:4px;">No saved travellers yet.</p>
                    @endforelse
                </div>
            </div>

            <!-- PREFERENCES -->
            <div id="tab-preferences" class="profile-tab-pane">
                <h2 class="tab-title">Preferences</h2>
                <p class="tab-subtitle">Tailor your experience on TYT Luxe.</p>
                @php $prefs = auth()->user()->preferences ?? []; @endphp
                <form method="POST" action="{{ route('profile.update') }}">
                    @csrf @method('patch')
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Preferred Currency</label>
                            <select name="preferences[currency]">
                                <option value="INR" {{ (old('preferences.currency', $prefs['currency'] ?? '') == 'INR') ? 'selected' : '' }}>INR (₹)</option>
                                <option value="USD" {{ (old('preferences.currency', $prefs['currency'] ?? '') == 'USD') ? 'selected' : '' }}>USD ($)</option>
                                <option value="EUR" {{ (old('preferences.currency', $prefs['currency'] ?? '') == 'EUR') ? 'selected' : '' }}>EUR (€)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Preferred Language</label>
                            <select name="preferences[language]">
                                <option value="English" {{ (old('preferences.language', $prefs['language'] ?? '') == 'English') ? 'selected' : '' }}>English</option>
                                <option value="Hindi" {{ (old('preferences.language', $prefs['language'] ?? '') == 'Hindi') ? 'selected' : '' }}>Hindi</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Hotel Room Preference</label>
                            <input type="text" name="preferences[hotel_room]" placeholder="e.g. High floor, Non-smoking" value="{{ old('preferences.hotel_room', $prefs['hotel_room'] ?? '') }}">
                        </div>
                        <div class="form-group">
                            <label>Flight Preference</label>
                            <input type="text" name="preferences[flight]" placeholder="e.g. Window seat, Extra legroom" value="{{ old('preferences.flight', $prefs['flight'] ?? '') }}">
                        </div>
                        <div class="form-group">
                            <label>Meal Preference</label>
                            <select name="preferences[meal]">
                                <option value="">Select Meal Preference</option>
                                <option value="Vegetarian" {{ (old('preferences.meal', $prefs['meal'] ?? '') == 'Vegetarian') ? 'selected' : '' }}>Vegetarian</option>
                                <option value="Non-Vegetarian" {{ (old('preferences.meal', $prefs['meal'] ?? '') == 'Non-Vegetarian') ? 'selected' : '' }}>Non-Vegetarian</option>
                                <option value="Vegan" {{ (old('preferences.meal', $prefs['meal'] ?? '') == 'Vegan') ? 'selected' : '' }}>Vegan</option>
                                <option value="Jain Meal" {{ (old('preferences.meal', $prefs['meal'] ?? '') == 'Jain Meal') ? 'selected' : '' }}>Jain Meal</option>
                                <option value="Halal" {{ (old('preferences.meal', $prefs['meal'] ?? '') == 'Halal') ? 'selected' : '' }}>Halal</option>
                                <option value="Kosher" {{ (old('preferences.meal', $prefs['meal'] ?? '') == 'Kosher') ? 'selected' : '' }}>Kosher</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary" style="margin-top: 32px;">Save Preferences</button>
                </form>
            </div>

            <!-- NOTIFICATIONS -->
            <div id="tab-notifications" class="profile-tab-pane">
                <h2 class="tab-title">Notifications</h2>
                <p class="tab-subtitle">Control how and when we contact you.</p>
                @php $notifs = auth()->user()->notifications ?? []; @endphp
                <form method="POST" action="{{ route('profile.update') }}">
                    @csrf @method('patch')

                    <h3 class="notif-group-label">Booking Updates</h3>
                    <div class="notif-card">
                        <label class="notif-row">
                            <span class="notif-icon"><i class="fa-solid fa-suitcase-rolling"></i></span>
                            <span class="notif-text">
                                <span class="notif-title">Booking Confirmations</span>
                                <span class="notif-desc">Emails when your booking is confirmed or its status changes.</span>
                            </span>
                            <span class="notif-toggle">
                                <input type="hidden" name="notifications[booking]" value="0">
                                <input type="checkbox" name="notifications[booking]" value="1" {{ (old('notifications.booking', $notifs['booking'] ?? 1) == 1) ? 'checked' : '' }}>
                                <span class="notif-toggle-track"></span>
                            </span>
                        </label>
                        <label class="notif-row">
                            <span class="notif-icon"><i class="fa-solid fa-rotate-left"></i></span>
                            <span class="notif-text">
                                <span class="notif-title">Cancellations &amp; Refunds</span>
                                <span class="notif-desc">Emails when a cancellation or refund is processed.</span>
                            </span>
                            <span class="notif-toggle">
                                <input type="hidden" name="notifications[cancellation]" value="0">
                                <input type="checkbox" name="notifications[cancellation]" value="1" {{ (old('notifications.cancellation', $notifs['cancellation'] ?? 1) == 1) ? 'checked' : '' }}>
                                <span class="notif-toggle-track"></span>
                            </span>
                        </label>
                    </div>

                    <h3 class="notif-group-label">Promotional</h3>
                    <div class="notif-card">
                        <label class="notif-row">
                            <span class="notif-icon"><i class="fa-solid fa-envelope"></i></span>
                            <span class="notif-text">
                                <span class="notif-title">Email</span>
                                <span class="notif-desc">Exclusive deals and offers sent to your inbox.</span>
                            </span>
                            <span class="notif-toggle">
                                <input type="hidden" name="notifications[promo_email]" value="0">
                                <input type="checkbox" name="notifications[promo_email]" value="1" {{ (old('notifications.promo_email', $notifs['promo_email'] ?? 0) == 1) ? 'checked' : '' }}>
                                <span class="notif-toggle-track"></span>
                            </span>
                        </label>
                        <label class="notif-row">
                            <span class="notif-icon"><i class="fa-solid fa-comment-sms"></i></span>
                            <span class="notif-text">
                                <span class="notif-title">SMS</span>
                                <span class="notif-desc">Quick deal alerts sent straight to your phone.</span>
                            </span>
                            <span class="notif-toggle">
                                <input type="hidden" name="notifications[promo_sms]" value="0">
                                <input type="checkbox" name="notifications[promo_sms]" value="1" {{ (old('notifications.promo_sms', $notifs['promo_sms'] ?? 0) == 1) ? 'checked' : '' }}>
                                <span class="notif-toggle-track"></span>
                            </span>
                        </label>
                        <label class="notif-row">
                            <span class="notif-icon"><i class="fa-brands fa-whatsapp"></i></span>
                            <span class="notif-text">
                                <span class="notif-title">WhatsApp</span>
                                <span class="notif-desc">Personalised offers and updates via WhatsApp.</span>
                            </span>
                            <span class="notif-toggle">
                                <input type="hidden" name="notifications[promo_whatsapp]" value="0">
                                <input type="checkbox" name="notifications[promo_whatsapp]" value="1" {{ (old('notifications.promo_whatsapp', $notifs['promo_whatsapp'] ?? 0) == 1) ? 'checked' : '' }}>
                                <span class="notif-toggle-track"></span>
                            </span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-primary" style="margin-top: 32px;">Save Notifications</button>
                </form>
            </div>

            <!-- SECURITY -->
            <div id="tab-security" class="profile-tab-pane">
                <h2 class="tab-title">Security</h2>
                <p class="tab-subtitle">Manage your password and active sessions.</p>

                <h4 style="margin-bottom:16px; color:#fff;">Change Password</h4>
                <form method="POST" action="{{ route('password.update') }}">
                    @csrf @method('put')
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label>Current Password</label>
                            <input type="password" name="current_password" required>
                            @error('current_password', 'updatePassword') <span style="color:#dc3545; font-size:13px;">{{ $message }}</span> @enderror
                        </div>
                        <div class="form-group">
                            <label>New Password</label>
                            <input type="password" name="password" required>
                            @error('password', 'updatePassword') <span style="color:#dc3545; font-size:13px;">{{ $message }}</span> @enderror
                        </div>
                        <div class="form-group">
                            <label>Confirm New Password</label>
                            <input type="password" name="password_confirmation" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary mt-2 mb-5">Update Password</button>
                </form>

                <hr style="border:0; border-top:1px solid #222; margin:40px 0;">

                <h4 style="margin-bottom:16px; color:#fff;">Active Sessions</h4>
                <p style="font-size:14px; color:var(--text-muted); margin-bottom:24px;">If necessary, you may log out of all of your other browser sessions across all of your devices. Some of your recent sessions are listed below; however, this list may not be exhaustive. If you feel your account has been compromised, you should also update your password.</p>
                
                <form method="POST" action="{{ route('profile.logout-other-devices') }}">
                    @csrf
                    <div class="form-group" style="max-width: 400px;">
                        <label>Current Password to confirm</label>
                        <input type="password" name="password" required>
                        @error('password') <span style="color:#dc3545; font-size:13px;">{{ $message }}</span> @enderror
                    </div>
                    <button type="submit" class="btn btn-outline-dark mt-2">Logout Other Browser Sessions</button>
                </form>
            </div>

            <!-- PRIVACY -->
            <div id="tab-privacy" class="profile-tab-pane">
                <h2 class="tab-title">Privacy & Account</h2>
                <p class="tab-subtitle">Manage your personal data and account status.</p>
                
                <h4 style="margin-bottom:16px; color:#fff;">Request Personal Data</h4>
                <p style="font-size:14px; color:var(--text-muted); margin-bottom:24px;">You can request a copy of all the personal data we hold about you.</p>
                <a href="{{ route('profile.export-data') }}" class="btn btn-outline-dark mb-5" style="text-decoration:none; display:inline-block;">Download My Data</a>

                <hr style="border:0; border-top:1px solid #222; margin:40px 0;">

                <h4 style="margin-bottom:16px; color:#dc3545;">Delete Account</h4>
                <p style="font-size:14px; color:var(--text-muted); margin-bottom:24px;">Once your account is deleted, all of its resources and data will be permanently deleted. Before deleting your account, please download any data or information that you wish to retain.</p>
                <form method="POST" action="{{ route('profile.destroy') }}" onsubmit="return confirm('Are you sure you want to permanently delete your account?');">
                    @csrf @method('delete')
                    <div class="form-group" style="max-width: 400px;">
                        <label>Current Password to confirm deletion</label>
                        <input type="password" name="password" required>
                        @error('password', 'userDeletion') <span style="color:#dc3545; font-size:13px;">{{ $message }}</span> @enderror
                    </div>
                    <button type="submit" class="btn btn-danger mt-2">Delete Account</button>
                </form>
            </div>

        </div>
    </div>
</section>

<!-- Modals -->
@include('profile.partials.profile-modals')

@endsection

@push('scripts')
<script>
    // Server values for this page's script (assets/js/profile/edit.js).
    window.profilePage = {{ Js::from(['packagesUrl' => route('packages'), 'flightsUrl' => route('flights'), 'hotelsUrl' => route('hotels'), 'govtIdCount' => count($govtIds ?? []) ?: 1]) }};
</script>
@pageScript('profile/edit')
@endpush
