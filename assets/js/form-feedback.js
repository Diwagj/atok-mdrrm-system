// Keep browser validation feedback visible beside the field after the popup closes.
document.addEventListener('invalid', function (event) {
    const field = event.target;
    if (!field.validity || field.type === 'hidden') return;
    let note = field.nextElementSibling;
    if (!note || !note.classList.contains('field-feedback')) {
        note = document.createElement('small');
        note.className = 'field-feedback d-block text-danger';
        field.after(note);
    }
    note.textContent = field.validationMessage;
    field.setAttribute('aria-invalid', 'true');
}, true);
document.addEventListener('input', function (event) {
    const field = event.target;
    const note = field.nextElementSibling;
    if (note && note.classList.contains('field-feedback') && field.validity.valid) {
        note.remove();
        field.removeAttribute('aria-invalid');
    }
});
