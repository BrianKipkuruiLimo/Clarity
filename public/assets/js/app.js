document.addEventListener('submit', () => {
    const submit = document.querySelector('[type="submit"]');
    if (submit) submit.disabled = true;
});
