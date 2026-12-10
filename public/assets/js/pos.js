document.querySelectorAll('[data-order-item]').forEach((item) => {
    item.addEventListener('change', () => item.closest('form')?.submit());
});
