let recordModal;
let recordModalElement;
let recordModalTrigger;

function buildRecordModal() {
    if (recordModal) return recordModal;

    recordModalElement = document.createElement('div');
    recordModalElement.className = 'modal fade record-view-modal';
    recordModalElement.tabIndex = -1;
    recordModalElement.setAttribute('aria-labelledby', 'record-view-modal-title');
    recordModalElement.setAttribute('aria-hidden', 'true');

    const dialog = document.createElement('div');
    dialog.className = 'modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl';
    const content = document.createElement('div');
    content.className = 'modal-content';
    const header = document.createElement('div');
    header.className = 'modal-header';
    const title = document.createElement('h2');
    title.className = 'modal-title h4';
    title.id = 'record-view-modal-title';
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close';
    close.setAttribute('data-bs-dismiss', 'modal');
    close.setAttribute('aria-label', 'Close');
    header.append(title, close);

    const body = document.createElement('div');
    body.className = 'modal-body record-view-modal-page';
    const footer = document.createElement('div');
    footer.className = 'modal-footer';
    footer.hidden = true;
    content.append(header, body, footer);
    dialog.append(content);
    recordModalElement.append(dialog);
    document.body.append(recordModalElement);

    recordModal = new bootstrap.Modal(recordModalElement);
    recordModalElement.addEventListener('hidden.bs.modal', () => {
        body.replaceChildren();
        recordModalTrigger?.focus();
    });

    return recordModal;
}

document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-record-modal-page][data-record-modal-url]');
    if (!trigger || !window.bootstrap?.Modal) return;

    const frameUrl = new URL(trigger.dataset.recordModalUrl, window.location.href);
    if (frameUrl.origin !== window.location.origin) return;
    event.preventDefault();
    const modal = buildRecordModal();
    recordModalTrigger = trigger;

    const title = recordModalElement.querySelector('#record-view-modal-title');
    const body = recordModalElement.querySelector('.modal-body');
    title.textContent = trigger.dataset.recordModalTitle || 'Record details';
    body.replaceChildren();

    const frame = document.createElement('iframe');
    frame.className = 'record-view-frame';
    frame.title = title.textContent;
    frame.src = frameUrl.href;
    body.append(frame);
    modal.show();
});
