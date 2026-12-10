const otpInput = document.querySelector('[name="code"]');
if (otpInput) {
    otpInput.addEventListener('input', () => {
        otpInput.value = otpInput.value.replace(/\D/g, '').slice(0, 6);
    });
}
