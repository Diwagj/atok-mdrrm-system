function workflowTitle(form) {
    if (form.dataset.modalTitle) return form.dataset.modalTitle;

    const formHeading = form.querySelector('h2, h3');
    if (formHeading) return formHeading.textContent.trim();

    const headings = Array.from(document.querySelectorAll('main h1, main h2, main h3'));
    const precedingHeadings = headings.filter(heading =>
        heading.compareDocumentPosition(form) & Node.DOCUMENT_POSITION_FOLLOWING
    );
    const precedingHeading = precedingHeadings[precedingHeadings.length - 1];

    return precedingHeading?.textContent.trim() || 'Complete this form';
}

function removeModalReturnLinks(container) {
    for (const link of container.querySelectorAll('a')) {
        const label = link.textContent.trim();
        if (!/^(?:cancel|return(?:\s|$)|back(?:\s|$))/i.test(label)) continue;
        const parent = link.parentElement;
        link.remove();
        if (parent?.tagName === 'P' && !parent.textContent.trim() && !parent.children.length) {
            parent.remove();
        }
    }
}

const workflowReturnKey = 'atok-workflow-return-url';
const workflowForm = document.querySelector('main form.workflow-form:not([data-ajax-action])');

window.addEventListener('pagehide', () => {
    if (!workflowForm) {
        sessionStorage.setItem(workflowReturnKey, window.location.href);
    }
});

function workflowReturnUrl() {
    const storedUrl = sessionStorage.getItem(workflowReturnKey);
    sessionStorage.removeItem(workflowReturnKey);

    if (storedUrl) {
        try {
            const previous = new URL(storedUrl);
            if (previous.origin === window.location.origin && previous.href !== window.location.href) {
                return previous.href;
            }
        } catch {
            sessionStorage.removeItem(workflowReturnKey);
        }
    }

    const current = new URL(window.location.href);
    const path = current.pathname;
    const query = current.searchParams;

    if (path.endsWith('/incidents/add.php')) {
        return new URL('index.php', current).href;
    }
    if (path.endsWith('/households/form.php')) {
        return new URL('index.php', current).href;
    }
    if (path.endsWith('/households/member.php') || path.endsWith('/households/enroll.php')) {
        return new URL('view.php?id=' + encodeURIComponent(query.get('id') || ''), current).href;
    }
    if (path.endsWith('/evacuation/view.php') && query.has('action')) {
        query.delete('action');
        return current.href;
    }
    if (
        path.endsWith('/evacuation/index.php') ||
        path.endsWith('/response_teams.php') ||
        path.endsWith('/relief_inventory/index.php') ||
        path.endsWith('/relief_inventory/movements.php') ||
        path.endsWith('/announcement.php') ||
        path.endsWith('/accounts.php') ||
        path.endsWith('/relief_distribution.php')
    ) {
        query.delete('action');
        query.delete('id');
        return current.href;
    }
    if (path.endsWith('/change_password.php')) {
        const home = document.querySelector('.navbar .nav-link[aria-current="page"]') ||
            document.querySelector('.navbar .nav-link[href*="/dashboard/"]');
        return home ? new URL(home.getAttribute('href'), current).href : current.origin + current.pathname.substring(0, current.pathname.lastIndexOf('/') + 1);
    }

    return new URL('./', current).href;
}

if (window.bootstrap?.Modal && !document.body.classList.contains('embedded-page')) {
    const forms = Array.from(document.querySelectorAll('main form.workflow-form:not([data-ajax-action])'))
        .filter(form => !form.closest('table, [hidden]'));
    const autoOpen = forms.length === 1;

    forms.forEach((form, index) => {
        const title = workflowTitle(form);
        const trigger = document.createElement('button');
        const modalId = 'workflow-modal-' + index;

        removeModalReturnLinks(form);

        const precedingElement = form.previousElementSibling;
        if (precedingElement) removeModalReturnLinks(precedingElement);

        trigger.type = 'button';
        trigger.className = 'btn btn-outline-primary workflow-modal-trigger';
        trigger.textContent = 'Open form: ' + title;
        trigger.setAttribute('data-bs-toggle', 'modal');
        trigger.setAttribute('data-bs-target', '#' + modalId);
        form.before(trigger);

        const modalElement = document.createElement('div');
        modalElement.className = 'modal fade workflow-modal';
        modalElement.id = modalId;
        modalElement.tabIndex = -1;
        modalElement.setAttribute('aria-labelledby', modalId + '-title');
        modalElement.setAttribute('aria-hidden', 'true');

        const modalDialog = document.createElement('div');
        modalDialog.className = 'modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg';

        const modalContent = document.createElement('div');
        modalContent.className = 'modal-content';

        const header = document.createElement('div');
        header.className = 'modal-header';

        const heading = document.createElement('h2');
        heading.className = 'modal-title h4';
        heading.id = modalId + '-title';
        heading.textContent = title;

        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-close';
        close.setAttribute('data-bs-dismiss', 'modal');
        close.setAttribute('aria-label', 'Close');
        header.append(heading, close);

        const body = document.createElement('div');
        body.className = 'modal-body workflow-modal-body';
        body.append(form);

        modalContent.append(header, body);
        modalDialog.append(modalContent);
        modalElement.append(modalDialog);
        document.body.append(modalElement);

        const modal = new bootstrap.Modal(modalElement);
        trigger.addEventListener('click', () => modal.show());
        modalElement.addEventListener('shown.bs.modal', () => {
            form.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])')?.focus({preventScroll: true});
            window.dispatchEvent(new Event('resize'));
        });
        modalElement.addEventListener('hidden.bs.modal', () => {
            if (autoOpen) {
                window.location.assign(workflowReturnUrl());
            } else {
                trigger.focus();
            }
        });

        const pageError = Array.from(document.querySelectorAll('main [role="alert"], main .feedback-error'))
            .find(error => error.compareDocumentPosition(form) & Node.DOCUMENT_POSITION_FOLLOWING);

        if (pageError) body.prepend(pageError);
        if (autoOpen) modal.show();
    });
}
