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
    if (!window.bootstrap?.Modal) {
        if (!window.confirm(message)) event.preventDefault();
        return;
    }
    event.preventDefault();
    const modalElement = document.createElement('div');
    modalElement.className = 'modal fade confirmation-modal';
    modalElement.tabIndex = -1;
    modalElement.setAttribute('aria-labelledby', 'confirmation-modal-title');
    modalElement.setAttribute('aria-hidden', 'true');
    const modalDialog = document.createElement('div');
    modalDialog.className = 'modal-dialog modal-dialog-centered';
    const modalContent = document.createElement('div');
    modalContent.className = 'modal-content';
    const modalHeader = document.createElement('div');
    modalHeader.className = 'modal-header';
    const heading = document.createElement('h2');
    heading.className = 'modal-title h4';
    heading.id = 'confirmation-modal-title';
    heading.textContent = 'Confirm action';
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close';
    close.setAttribute('data-bs-dismiss', 'modal');
    close.setAttribute('aria-label', 'Close and cancel action');
    modalHeader.append(heading, close);
    const question = document.createElement('p');
    question.className = 'mb-0';
    question.textContent = message;
    const confirm = document.createElement('button');
    confirm.textContent = button?.textContent.trim() || 'Confirm';
    confirm.className = 'btn btn-primary';
    const actions = document.createElement('div');
    actions.className = 'modal-footer';
    actions.append(confirm);
    const modalBody = document.createElement('div');
    modalBody.className = 'modal-body';
    modalBody.append(question);
    modalContent.append(modalHeader, modalBody, actions);
    modalDialog.append(modalContent);
    modalElement.append(modalDialog);
    document.body.append(modalElement);
    const modal = new bootstrap.Modal(modalElement);
    let confirmed = false;
    confirm.addEventListener('click', () => {
        confirmed = true;
        modal.hide();
    });
    modalElement.addEventListener('hidden.bs.modal', () => {
        modal.dispose();
        modalElement.remove();
        button?.focus();
        if (confirmed) {
            form.dataset.confirmed = 'yes';
            form.requestSubmit(button || undefined);
        }
    });
    modalElement.addEventListener('shown.bs.modal', () => close.focus(), {once: true});
    modal.show();
});
