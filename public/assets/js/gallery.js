document.querySelectorAll('[data-project-reference]').forEach((button) => {
    button.addEventListener('click', () => {
        window.location.assign('/pos/order?reference=' + encodeURIComponent(button.dataset.projectReference));
    });
});
