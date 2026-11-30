// Moved from resources/views/auth/reset-password.blade.php
document.addEventListener('DOMContentLoaded', function() {
    const passwordInput = document.getElementById('password');
    const submitBtn = document.getElementById('submitBtn');

    const reqLength = document.getElementById('req-length');
    const reqUppercase = document.getElementById('req-uppercase');
    const reqLowercase = document.getElementById('req-lowercase');
    const reqNumber = document.getElementById('req-number');
    const reqSpecial = document.getElementById('req-special');
    const reqSpaces = document.getElementById('req-spaces');

    function validatePassword() {
        const val = passwordInput.value;
        let allValid = true;

        // Length >= 8
        if (val.length >= 8) {
            reqLength.classList.add('valid');
            reqLength.querySelector('i').className = 'fa-solid fa-check';
            reqLength.querySelector('i').style.color = '#2ecc71';
        } else {
            reqLength.classList.remove('valid');
            reqLength.querySelector('i').className = 'fa-solid fa-xmark';
            reqLength.querySelector('i').style.color = '#e74c3c';
            allValid = false;
        }

        // Uppercase
        if (/[A-Z]/.test(val)) {
            reqUppercase.classList.add('valid');
            reqUppercase.querySelector('i').className = 'fa-solid fa-check';
            reqUppercase.querySelector('i').style.color = '#2ecc71';
        } else {
            reqUppercase.classList.remove('valid');
            reqUppercase.querySelector('i').className = 'fa-solid fa-xmark';
            reqUppercase.querySelector('i').style.color = '#e74c3c';
            allValid = false;
        }

        // Lowercase
        if (/[a-z]/.test(val)) {
            reqLowercase.classList.add('valid');
            reqLowercase.querySelector('i').className = 'fa-solid fa-check';
            reqLowercase.querySelector('i').style.color = '#2ecc71';
        } else {
            reqLowercase.classList.remove('valid');
            reqLowercase.querySelector('i').className = 'fa-solid fa-xmark';
            reqLowercase.querySelector('i').style.color = '#e74c3c';
            allValid = false;
        }

        // Number
        if (/[0-9]/.test(val)) {
            reqNumber.classList.add('valid');
            reqNumber.querySelector('i').className = 'fa-solid fa-check';
            reqNumber.querySelector('i').style.color = '#2ecc71';
        } else {
            reqNumber.classList.remove('valid');
            reqNumber.querySelector('i').className = 'fa-solid fa-xmark';
            reqNumber.querySelector('i').style.color = '#e74c3c';
            allValid = false;
        }

        // Special Character
        if (/[!@#$%^&*(),.?":{}|<>\-_\+=\/\[\]\\;'`~]/.test(val)) {
            reqSpecial.classList.add('valid');
            reqSpecial.querySelector('i').className = 'fa-solid fa-check';
            reqSpecial.querySelector('i').style.color = '#2ecc71';
        } else {
            reqSpecial.classList.remove('valid');
            reqSpecial.querySelector('i').className = 'fa-solid fa-xmark';
            reqSpecial.querySelector('i').style.color = '#e74c3c';
            allValid = false;
        }

        // No Spaces
        if (val.length > 0 && !/\s/.test(val)) {
            reqSpaces.classList.add('valid');
            reqSpaces.querySelector('i').className = 'fa-solid fa-check';
            reqSpaces.querySelector('i').style.color = '#2ecc71';
        } else if (val.length === 0) {
            reqSpaces.classList.add('valid'); // Empty is technically no spaces, but overall invalid
            reqSpaces.querySelector('i').className = 'fa-solid fa-check';
            reqSpaces.querySelector('i').style.color = '#2ecc71';
        } else {
            reqSpaces.classList.remove('valid');
            reqSpaces.querySelector('i').className = 'fa-solid fa-xmark';
            reqSpaces.querySelector('i').style.color = '#e74c3c';
            allValid = false;
        }
    }

    passwordInput.addEventListener('input', validatePassword);
    // Run once on load in case of auto-fill
    validatePassword();
});
