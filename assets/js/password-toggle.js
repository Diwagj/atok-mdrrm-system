document.querySelectorAll('input[type="password"]').forEach((input, index) => {
    if (!input.id) {
        let id = `password-input-${index + 1}`;
        while (document.getElementById(id)) {
            id += '-field';
        }
        input.id = id;
    }

    const control = document.createElement('div');
    control.className = 'password-toggle-control';
    input.parentNode.insertBefore(control, input);
    control.append(input);

    const toggle = document.createElement('button');
    toggle.className = 'btn btn-outline-secondary password-toggle-button';
    toggle.type = 'button';
    toggle.textContent = 'Show';
    toggle.setAttribute('aria-controls', input.id);
    toggle.setAttribute('aria-label', 'Show password');
    toggle.setAttribute('aria-pressed', 'false');
    control.append(toggle);

    toggle.addEventListener('click', () => {
        const showing = input.type === 'password';
        input.type = showing ? 'text' : 'password';
        toggle.textContent = showing ? 'Hide' : 'Show';
        toggle.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
        toggle.setAttribute('aria-pressed', String(showing));
    });
});
