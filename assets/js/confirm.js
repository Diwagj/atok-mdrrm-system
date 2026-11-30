// One confirmation per action; repeated clicks and resubmits are ignored.

function alreadyConfirmed(form) {
    return form.dataset.confirmed === '1';
}

document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        if (alreadyConfirmed(form)) {
            event.preventDefault();
            return;
        }
        if (form.hasAttribute('data-blocked')) {
            const note = document.getElementById('archive-blocked');
            if (note) {
                note.classList.remove('d-none');
            }
            event.preventDefault();
            return;
        }
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            return;
        }
        form.dataset.confirmed = '1';
    });
});

document.querySelectorAll('button[data-confirm]').forEach(function (button) {
    button.addEventListener('click', function (event) {
        const form = button.form;
        if (form && alreadyConfirmed(form)) {
            event.preventDefault();
            return;
        }
        if (!window.confirm(button.dataset.confirm)) {
            event.preventDefault();
            return;
        }
        if (form) {
            form.dataset.confirmed = '1';
        }
    });
});
