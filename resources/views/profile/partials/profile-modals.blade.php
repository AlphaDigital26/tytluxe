@pageStyle('profile/partials/profile-modals')

<!-- Traveller Modal Overlay -->
<div class="co-traveller-modal-overlay" id="travellerModalOverlay">
    <div class="co-traveller-modal-box">
        <form id="travellerForm" method="POST" action="{{ route('profile.traveller.store') }}">
            @csrf
            <input type="hidden" name="_method" id="travellerMethod" value="POST">
            
            <!-- Header -->
            <div class="co-traveller-modal-header">
                <h2><i class="fa-solid fa-arrow-left" onclick="closeTravellerModal()"></i> <span id="travellerModalTitle">Add New Co-Traveller</span></h2>
                <div class="co-traveller-header-actions">
                    <button type="button" class="co-traveller-btn-cancel" onclick="closeTravellerModal()">Cancel</button>
                    <button type="submit" class="co-traveller-btn-save">Save</button>
                </div>
            </div>

            <!-- Body -->
            <div class="co-traveller-modal-body">
                
                <div class="co-traveller-note">
                    <i class="fa-regular fa-address-card"></i>
                    <p>Please double check if your First and Last name, Gender & Date of Birth match your Govt. ID such as Aadhaar or Passport</p>
                </div>

                <div class="co-traveller-section-title" style="margin-top: 0;">General Information</div>
                
                <div class="co-traveller-grid">
                    <div class="ct-input-group">
                        <label>First & Middle Name</label>
                        <input type="text" name="first_name" id="travellerFirstName" class="ct-input" required>
                    </div>
                    <div class="ct-input-group">
                        <label>Last Name</label>
                        <input type="text" name="last_name" id="travellerLastName" class="ct-input" required>
                    </div>
                </div>

                <div class="co-traveller-grid co-traveller-grid-3">
                    <div class="ct-input-group">
                        <label>Gender</label>
                        <select name="gender" id="travellerGender" class="ct-input">
                            <option value="">Select</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                    </div>
                    <div class="ct-input-group">
                        <label>Date of Birth</label>
                        <input type="date" name="dob" id="travellerDob" class="ct-input">
                    </div>
                    <div class="ct-input-group">
                        <label>Nationality</label>
                        <select name="nationality" id="travellerNationality" class="ct-input">
                            <option value="">Select</option>
                            @php
                                $countries = ['Indian','American','British','Australian','Canadian','French','German','Japanese','Chinese','Singaporean','Emirati','South African','Brazilian','Mexican','Italian','Spanish','Russian','Korean','Dutch','Swedish','Swiss','Norwegian','Danish','Finnish','Belgian','Austrian','Portuguese','Greek','Polish','Czech','Hungarian','Romanian','Turkish','Egyptian','Kenyan','Nigerian','Ghanaian','Bangladeshi','Pakistani','Sri Lankan','Nepali','Bhutanese','Maldivian','Thai','Malaysian','Indonesian','Filipino','Vietnamese','Burmese','Cambodian','Laotian'];
                            @endphp
                            @foreach($countries as $country)
                                <option value="{{ $country }}">{{ $country }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="ct-input-group">
                    <label>Relationship with Traveller</label>
                    <div class="relationship-container" id="relationshipContainer">
                        @php $relations = ['Spouse', 'Child', 'Sibling', 'GrandParent', 'Friend', 'Parent', 'Colleague', 'Relative', 'Parent In law', 'Other']; @endphp
                        @foreach($relations as $index => $rel)
                            <input type="radio" name="relationship" id="rel_{{ $index }}" value="{{ $rel }}">
                            <label for="rel_{{ $index }}">{{ $rel }}</label>
                        @endforeach
                    </div>
                    <div class="ct-helper-text">This helps to give us personalised travel recommendations when travelling</div>
                </div>

                <div class="co-traveller-grid">
                    <div class="ct-input-group">
                        <label>Meal Preference</label>
                        <select name="meal_preference" id="travellerMeal" class="ct-input">
                            <option value="">Select</option>
                            <option value="Vegetarian">Vegetarian</option>
                            <option value="Non-Vegetarian">Non-Vegetarian</option>
                            <option value="Vegan">Vegan</option>
                            <option value="Jain Meal">Jain Meal</option>
                            <option value="Halal">Halal</option>
                            <option value="Kosher">Kosher</option>
                        </select>
                    </div>
                    <div class="ct-input-group">
                        <label>Train Berth Preference</label>
                        <select name="train_berth_preference" id="travellerBerth" class="ct-input">
                            <option value="">Select</option>
                            <option value="Lower">Lower</option>
                            <option value="Middle">Middle</option>
                            <option value="Upper">Upper</option>
                            <option value="Side Lower">Side Lower</option>
                            <option value="Side Upper">Side Upper</option>
                        </select>
                    </div>
                </div>

                <div class="co-traveller-section-title">Passport Details</div>
                
                <div class="co-traveller-grid">
                    <div class="ct-input-group">
                        <label>Passport No.</label>
                        <input type="text" name="passport_number" id="travellerPassportNumber" class="ct-input">
                    </div>
                    <div class="ct-input-group">
                        <label>Expiry Date</label>
                        <input type="date" name="passport_expiry" id="travellerPassportExpiry" class="ct-input">
                    </div>
                </div>
                
                <div class="co-traveller-grid">
                    <div class="ct-input-group">
                        <label>Issuing Country</label>
                        <select name="passport_issuing_country" id="travellerPassportCountry" class="ct-input">
                            <option value="">Select</option>
                            @foreach($countries as $country)
                                <option value="{{ $country }}">{{ $country }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="co-traveller-section-title">Add contact information to receive booking details & other alerts</div>

                <div class="co-traveller-grid">
                    <div class="ct-input-group">
                        <label>Mobile Number</label>
                        <div class="phone-input-wrapper">
                            @php
                                $countryCodes = [
                                    '+91' => 'India (+91)',
                                    '+1' => 'USA/Canada (+1)',
                                    '+44' => 'UK (+44)',
                                    '+61' => 'Australia (+61)',
                                    '+971' => 'UAE (+971)',
                                    '+65' => 'Singapore (+65)',
                                ];
                            @endphp
                            <!-- Assuming phone string might contain the code, or for simplicity we just prepend it on submit if needed. For now, treating phone as single string in DB, but UI separates it. Let's merge them via JS on submit, or simply rely on standard input -->
                            <select id="countryCodeSelect" class="ct-input">
                                @foreach($countryCodes as $code => $label)
                                    <option value="{{ $code }}">{{ $code }}</option>
                                @endforeach
                            </select>
                            <input type="text" id="mobileNumberInput" class="ct-input" placeholder="Mobile Number">
                            <input type="hidden" name="phone" id="travellerPhone">
                        </div>
                    </div>
                    <div class="ct-input-group">
                        <label>Email ID</label>
                        <input type="email" name="email" id="travellerEmail" class="ct-input" placeholder="Email ID">
                    </div>
                </div>


            </div>
        </form>
    </div>
</div>

<script>
    document.getElementById('travellerForm').addEventListener('submit', function(e) {
        // Merge country code and mobile number
        const code = document.getElementById('countryCodeSelect').value;
        const number = document.getElementById('mobileNumberInput').value;
        if(number) {
            document.getElementById('travellerPhone').value = code + ' ' + number;
        } else {
            document.getElementById('travellerPhone').value = '';
        }
    });

    function openTravellerModal() {
        document.getElementById('travellerModalOverlay').classList.add('show');
        document.body.style.overflow = 'hidden';
        
        // Reset form for "New"
        document.getElementById('travellerForm').reset();
        document.getElementById('travellerForm').action = "{{ route('profile.traveller.store') }}";
        document.getElementById('travellerMethod').value = 'POST';
        document.getElementById('travellerModalTitle').innerText = 'Add New Co-Traveller';
        
        // Uncheck radios
        document.querySelectorAll('input[name="relationship"]').forEach(r => r.checked = false);
    }

    function editTraveller(id, data) {
        document.getElementById('travellerModalOverlay').classList.add('show');
        document.body.style.overflow = 'hidden';
        
        document.getElementById('travellerForm').action = `/profile/traveller/${id}`;
        document.getElementById('travellerMethod').value = 'PATCH';
        document.getElementById('travellerModalTitle').innerText = 'Edit Co-Traveller';

        document.getElementById('travellerFirstName').value = data.first_name || '';
        document.getElementById('travellerLastName').value = data.last_name || '';
        document.getElementById('travellerDob').value = data.dob ? data.dob.split('T')[0] : '';
        document.getElementById('travellerGender').value = data.gender || '';
        document.getElementById('travellerNationality').value = data.nationality || '';
        
        // Set relationship radio
        if (data.relationship) {
            const radio = document.querySelector(`input[name="relationship"][value="${data.relationship}"]`);
            if (radio) radio.checked = true;
        } else {
            document.querySelectorAll('input[name="relationship"]').forEach(r => r.checked = false);
        }

        document.getElementById('travellerMeal').value = data.meal_preference || '';
        document.getElementById('travellerBerth').value = data.train_berth_preference || '';
        
        document.getElementById('travellerPassportNumber').value = data.passport_number || '';
        document.getElementById('travellerPassportExpiry').value = data.passport_expiry ? data.passport_expiry.split('T')[0] : '';
        document.getElementById('travellerPassportCountry').value = data.passport_issuing_country || '';

        // Handle phone splitting
        if (data.phone) {
            const parts = data.phone.split(' ');
            if (parts.length > 1) {
                document.getElementById('countryCodeSelect').value = parts[0];
                document.getElementById('mobileNumberInput').value = parts.slice(1).join(' ');
            } else {
                document.getElementById('mobileNumberInput').value = data.phone;
            }
        } else {
            document.getElementById('countryCodeSelect').value = '+91';
            document.getElementById('mobileNumberInput').value = '';
        }

        document.getElementById('travellerEmail').value = data.email || '';
    }

    function closeTravellerModal() {
        document.getElementById('travellerModalOverlay').classList.remove('show');
        document.body.style.overflow = '';
    }

    // Close when clicking outside box
    document.getElementById('travellerModalOverlay').addEventListener('mousedown', function(e) {
        if(e.target === this) {
            closeTravellerModal();
        }
    });
</script>
