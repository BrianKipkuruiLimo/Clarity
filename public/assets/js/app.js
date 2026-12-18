'use strict';

// Ask before destructive actions: <form data-confirm="Void this payment?">, or on a single
// submit button when a form has several (the button's question wins).
// Inline onsubmit handlers are blocked by the Content-Security-Policy, so this lives here.
document.addEventListener('submit', (event) => {
    const form = event.target;
    const question = (event.submitter && event.submitter.dataset.confirm) || form.dataset.confirm;
    if (question && !window.confirm(question)) {
        event.preventDefault();
        return;
    }
    // Prevent double submission of the button that was actually pressed.
    const submitter = event.submitter;
    if (submitter && !form.hasAttribute('data-allow-resubmit')) {
        window.setTimeout(() => { submitter.disabled = true; }, 0);
    }
});
