// Keep browser validation feedback visible beside the field after the popup closes.
let feedbackId = 0;
const formsWithInvalidFields = new WeakSet();

function revealFeedback(target) {
    const modal = target.closest('.modal');
    const reveal = () => {
        target.scrollIntoView({
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
            block: 'center',
            inline: 'nearest'
        });
        if (target.matches('input, select, textarea, button')) {
            target.focus({preventScroll: true});
        } else {
            target.tabIndex = -1;
            target.focus({preventScroll: true});
        }
    };

    if (modal && !modal.classList.contains('show')) {
        modal.addEventListener('shown.bs.modal', reveal, {once: true});
        if (window.bootstrap?.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
        }
        return;
    }

    reveal();
}

function validationMessage(field) {
    if (field.validity.patternMismatch && field.title) return field.title;
    if (field.validity.valueMissing && field.type === 'checkbox') return 'Select this box to continue.';
    if (field.validity.valueMissing && field.labels?.length) {
        const label = field.labels[0].cloneNode(true);
        label.querySelectorAll('input,select,textarea,button,[role="alert"],.field-feedback').forEach(control => control.remove());
        const labelText = label.textContent.trim().replace(/\s+/g, ' ').toLowerCase();
        if (labelText) {
            return field.tagName === 'SELECT'
                ? `Choose ${labelText}.`
                : `Enter ${labelText}.`;
        }
    }
    return field.validationMessage;
}

document.addEventListener('invalid', function (event) {
    const field = event.target;
    if (!field.validity || field.type === 'hidden') return;
    let note = field.nextElementSibling;
    if (!note || !note.classList.contains('field-feedback')) {
        note = document.createElement('small');
        note.className = 'field-feedback d-block text-danger';
        note.id = 'field-feedback-' + (++feedbackId);
        field.after(note);
    }
    note.textContent = validationMessage(field);
    field.setAttribute('aria-invalid', 'true');
    field.classList.add('is-invalid');
    const descriptions = new Set((field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
    descriptions.add(note.id);
    field.setAttribute('aria-describedby', Array.from(descriptions).join(' '));
    const form = field.form;
    if (form && !formsWithInvalidFields.has(form)) {
        formsWithInvalidFields.add(form);
        revealFeedback(field);
        window.setTimeout(() => formsWithInvalidFields.delete(form), 0);
    }
}, true);
function clearResolvedFeedback(event) {
    const field = event.target;
    if (!field.validity) return;
    const note = field.nextElementSibling;
    if (note && note.classList.contains('field-feedback')) {
        if (field.validity.valid) {
            const descriptions = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id !== note.id);
            if (descriptions.length) field.setAttribute('aria-describedby', descriptions.join(' '));
            else field.removeAttribute('aria-describedby');
            note.remove();
            field.removeAttribute('aria-invalid');
            field.classList.remove('is-invalid');
        } else {
            note.textContent = validationMessage(field);
        }
    }
}
document.addEventListener('input', clearResolvedFeedback);
document.addEventListener('change', clearResolvedFeedback);

for (const form of document.querySelectorAll('form')) {
    const password = form.querySelector('input[name="password"]');
    const confirmation = form.querySelector('input[name="confirm"]');
    if (!password || !confirmation) continue;
    const checkConfirmation = () => {
        confirmation.setCustomValidity(
            confirmation.value && confirmation.value !== password.value ? 'Passwords do not match.' : ''
        );
        clearResolvedFeedback({target: confirmation});
    };
    password.addEventListener('input', checkConfirmation);
    confirmation.addEventListener('input', checkConfirmation);
}

document.addEventListener('DOMContentLoaded', function () {
    const error = document.querySelector('[role="alert"]');
    if (!error) return;
    revealFeedback(error);
});
