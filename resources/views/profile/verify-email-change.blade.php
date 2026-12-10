<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirm New Email - TYT Luxe</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}">
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Inter:wght@300;400;500;600&family=Playfair+Display:ital,wght@0,400;0,600;0,700;1,400&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="{{ asset('assets/vendor/fontawesome/css/all.min.css') }}?v=6.6.0">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}?v={{ @filemtime(public_path('assets/css/style.css')) }}">
    @pageStyle('profile/verify-email-change')
</head>
<body>

<div class="auth-page-wrapper">
    <!-- Left Side: Animated Grid -->
    <div class="auth-image-side" style="padding: 0; position: relative; background: #000; overflow: hidden;">
        <div class="auth-grid-scroll">
            <div class="grid-column col-up">
                <img src="{{ asset('assets/images/Hotel Collections 1.webp') }}" alt="Hotel">
                <img src="{{ asset('assets/images/Cruise Experiences 1.webp') }}" alt="Cruise">
                <img src="{{ asset('assets/images/Hotel Collections 3-600.webp') }}" alt="Hotel">
                <img src="{{ asset('assets/images/29788-15-hotel_carousel_large-700.webp') }}" alt="Flight">
                <img src="{{ asset('assets/images/Cruise Experiences 2.webp') }}" alt="Cruise">
                <!-- Duplicate for infinite scroll -->
                <img src="{{ asset('assets/images/Hotel Collections 1.webp') }}" alt="Hotel">
                <img src="{{ asset('assets/images/Cruise Experiences 1.webp') }}" alt="Cruise">
                <img src="{{ asset('assets/images/Hotel Collections 3-600.webp') }}" alt="Hotel">
                <img src="{{ asset('assets/images/29788-15-hotel_carousel_large-700.webp') }}" alt="Flight">
                <img src="{{ asset('assets/images/Cruise Experiences 2.webp') }}" alt="Cruise">
            </div>
            <div class="grid-column col-down">
                <img src="{{ asset('assets/images/Hotel Collections 2-500.webp') }}" alt="Hotel">
                <img src="{{ asset('assets/images/Carousel.webp') }}" alt="Carousel">
                <img src="{{ asset('assets/images/Cruise Experiences 3.webp') }}" alt="Cruise">
                <img src="{{ asset('assets/images/Hotel Collections 4-600.webp') }}" alt="Hotel">
                <img src="{{ asset('assets/images/cruise-ship-is-docked-night-with-word-cruise-side_916191-10755.jpg') }}" alt="Cruise">
                <!-- Duplicate for infinite scroll -->
                <img src="{{ asset('assets/images/Hotel Collections 2-500.webp') }}" alt="Hotel">
                <img src="{{ asset('assets/images/Carousel.webp') }}" alt="Carousel">
                <img src="{{ asset('assets/images/Cruise Experiences 3.webp') }}" alt="Cruise">
                <img src="{{ asset('assets/images/Hotel Collections 4-600.webp') }}" alt="Hotel">
                <img src="{{ asset('assets/images/cruise-ship-is-docked-night-with-word-cruise-side_916191-10755.jpg') }}" alt="Cruise">
            </div>
        </div>
        <div class="auth-bg-overlay"></div>
        <div class="auth-image-content" style="position: relative; z-index: 10; padding: 40px; text-align: center;">
            <img src="{{ asset('assets/images/tyt-logo.webp') }}" alt="TYT Luxe" style="max-width: 150px; margin-bottom: 20px; display: inline-block;">
            <h2>Elevate Your Journey.</h2>
            <p>Experience world-class flights, luxury cruises, and exclusive handpicked hotels tailored for you.</p>
        </div>
    </div>

    <!-- Right Side: OTP Form -->
    <div class="auth-form-side">
        <a href="{{ route('profile.edit') }}" class="auth-back-btn"><i class="fa-solid fa-arrow-left"></i> Back to My Profile</a>

        <div class="auth-form-container">

            <!-- Icon -->
            <div style="text-align: center; margin-bottom: 18px;">
                <div style="display: inline-flex; align-items: center; justify-content: center; width: 60px; height: 60px; background: linear-gradient(135deg, #0a0a0a, #2a2a2a); border-radius: 50%; margin-bottom: 10px;">
                    <i class="fa-solid fa-envelope-circle-check" style="font-size: 24px; color: #d4af37;"></i>
                </div>
            </div>

            <h2 style="text-align: center;">Confirm Your New Email</h2>
            <p class="auth-modal-subtitle" style="text-align: center;">Enter the 6-digit code we sent to your new email address. Your email changes only after this.</p>

            {{-- Session alerts --}}
            @if(session('success'))
                <div class="otp-alert success"><i class="fa-solid fa-circle-check"></i> {{ session('success') }}</div>
            @endif
            @if(session('info'))
                <div class="otp-alert info"><i class="fa-solid fa-circle-info"></i> {{ session('info') }}</div>
            @endif
            @if($errors->has('otp'))
                <div class="otp-alert error"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first('otp') }}</div>
            @endif
            @if($errors->has('email'))
                <div class="otp-alert error"><i class="fa-solid fa-circle-exclamation"></i> {{ $errors->first('email') }}</div>
            @endif

            {{-- Email hint --}}
            <div class="email-hint">
                <i class="fa-regular fa-envelope"></i>
                <span>Code sent to <strong>{{ $newEmail }}</strong></span>
            </div>

            {{-- OTP Verification Form --}}
            <form method="POST" action="{{ route('profile.email.verify.submit') }}" id="otpForm">
                @csrf
                {{-- Hidden input that gets populated by JS --}}
                <input type="hidden" name="otp" id="otpHiddenInput">

                {{-- 6 digit boxes --}}
                <div class="otp-inputs" id="otpInputs">
                    <input class="otp-digit" type="text" maxlength="1" inputmode="numeric" autocomplete="one-time-code" id="d1">
                    <input class="otp-digit" type="text" maxlength="1" inputmode="numeric" id="d2">
                    <input class="otp-digit" type="text" maxlength="1" inputmode="numeric" id="d3">
                    <input class="otp-digit" type="text" maxlength="1" inputmode="numeric" id="d4">
                    <input class="otp-digit" type="text" maxlength="1" inputmode="numeric" id="d5">
                    <input class="otp-digit" type="text" maxlength="1" inputmode="numeric" id="d6">
                </div>

                <p style="text-align:center; font-size:12px; color:#999; margin:-14px 0 10px;">The code is valid for {{ \App\Http\Controllers\Auth\OtpController::CODE_VALID_MINUTES }} minutes.</p>
                {{-- Countdown timer --}}
                <div class="otp-countdown" id="otpCountdown">
                    Resend code in <span id="timerDisplay">01:00</span>
                </div>

                <button type="submit" class="auth-submit-btn" id="verifyBtn" style="margin-top: 20px;" disabled>
                    Confirm New Email
                </button>
            </form>

            {{-- Resend form --}}
            <div class="otp-resend-row" style="margin-top: 16px;">
                Didn't receive the code?
                <form method="POST" action="{{ route('profile.email.resend') }}" style="display: inline;" id="resendForm">
                    @csrf
                    <button type="submit" class="otp-resend-btn" id="resendBtn" disabled>
                        Resend Code
                    </button>
                </form>
            </div>

            {{-- Keep the current email --}}
            <div class="otp-resend-row" style="margin-top: 10px;">
                <form method="POST" action="{{ route('profile.email.cancel') }}" style="display: inline;">
                    @csrf
                    <button type="submit" class="otp-resend-btn" style="color:#888;">Cancel — keep my current email</button>
                </form>
            </div>

        </div>
    </div>
</div>

<script>
(function () {
    // ─── Digit Input Logic ────────────────────────────────────────────
    const digits    = Array.from(document.querySelectorAll('.otp-digit'));
    const hidden    = document.getElementById('otpHiddenInput');
    const verifyBtn = document.getElementById('verifyBtn');

    function getOtpValue() {
        return digits.map(d => d.value).join('');
    }

    function updateHidden() {
        const val = getOtpValue();
        hidden.value = val;
        // Enable submit only when all 6 digits filled
        verifyBtn.disabled = val.length < 6;
    }

    digits.forEach((input, idx) => {
        input.addEventListener('input', function (e) {
            // Allow only digits
            this.value = this.value.replace(/[^0-9]/g, '').slice(-1);
            this.classList.toggle('filled', this.value !== '');

            updateHidden();

            // Auto-advance
            if (this.value && idx < digits.length - 1) {
                digits[idx + 1].focus();
            }
        });

        input.addEventListener('keydown', function (e) {
            // Backspace: clear & go back
            if (e.key === 'Backspace' && !this.value && idx > 0) {
                digits[idx - 1].focus();
                digits[idx - 1].value = '';
                digits[idx - 1].classList.remove('filled');
                updateHidden();
            }
            // Arrow keys
            if (e.key === 'ArrowLeft'  && idx > 0)               digits[idx - 1].focus();
            if (e.key === 'ArrowRight' && idx < digits.length - 1) digits[idx + 1].focus();
        });

        // Handle paste (e.g. from SMS autofill)
        input.addEventListener('paste', function (e) {
            e.preventDefault();
            const text = (e.clipboardData || window.clipboardData).getData('text').replace(/[^0-9]/g, '');
            text.split('').slice(0, 6).forEach((ch, i) => {
                if (digits[i]) {
                    digits[i].value = ch;
                    digits[i].classList.add('filled');
                }
            });
            updateHidden();
            // Focus last filled or last
            const next = Math.min(text.length, digits.length - 1);
            digits[next].focus();
        });
    });

    // Auto-focus first box
    digits[0].focus();

    // ─── Countdown Timer ─────────────────────────────────────────────
    const DURATION_SECONDS = 60; // 1 minute
    const resendBtn        = document.getElementById('resendBtn');
    const countdownEl      = document.getElementById('otpCountdown');
    const timerDisplay     = document.getElementById('timerDisplay');

    let secondsLeft = DURATION_SECONDS;

    function formatTime(s) {
        const m = Math.floor(s / 60);
        const sec = s % 60;
        return String(m).padStart(2, '0') + ':' + String(sec).padStart(2, '0');
    }

    timerDisplay.textContent = formatTime(secondsLeft);

    const timer = setInterval(function () {
        secondsLeft--;

        if (secondsLeft <= 0) {
            clearInterval(timer);
            countdownEl.innerHTML = '<span>You can now resend the code</span>';
            resendBtn.disabled = false;
        } else {
            timerDisplay.textContent = formatTime(secondsLeft);
        }
    }, 1000);

    // ─── Mark digits as error if validation failed ────────────────────
    @if($errors->has('otp'))
        digits.forEach(d => d.classList.add('error'));
    @endif
})();
</script>

</body>
</html>
