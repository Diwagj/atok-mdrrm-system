// Preserve the clicked button's name and value when the user confirms.
document.addEventListener('submit', function (event) {
    const form = event.target;
    const button = event.submitter;
    const message = button?.dataset.confirm || form.dataset.confirm;
    if (!message || event.defaultPrevented) return;
    if (form.hasAttribute('data-blocked')) {
        event.preventDefault();
        document.getElementById('archive-blocked')?.classList.remove('d-none');
        return;
    }
    if (form.dataset.confirmed === 'yes') {
        delete form.dataset.confirmed;
        return;
    }
    if (typeof HTMLDialogElement === 'undefined') {
        if (!window.confirm(message)) event.preventDefault();
        return;
    }
    event.preventDefault();
    const dialog = document.createElement('dialog');
    dialog.setAttribute('aria-label', 'Confirm action');
    const question = document.createElement('p');
    question.textContent = message;
    const cancel = document.createElement('button');
    cancel.textContent = 'Cancel';
    cancel.className = 'btn btn-outline-secondary me-2';
    const confirm = document.createElement('button');
    confirm.textContent = button?.textContent.trim() || 'Confirm';
    confirm.className = 'btn btn-primary';
    cancel.onclick = () => dialog.close();
    confirm.onclick = () => dialog.close('confirmed');
    dialog.append(question, cancel, confirm);
    document.body.append(dialog);
    dialog.addEventListener('close', () => {
        dialog.remove();
        button?.focus();
        if (dialog.returnValue === 'confirmed') {
            form.dataset.confirmed = 'yes';
            form.requestSubmit(button || undefined);
        }
    });
    dialog.showModal();
    cancel.focus();
});
