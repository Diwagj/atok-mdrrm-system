// Toggle the display without changing the password value.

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
    toggle.className = 'password-toggle-button';
    toggle.type = 'button';
    toggle.setAttribute('aria-controls', input.id);
    toggle.setAttribute('aria-label', 'Show password');
    toggle.setAttribute('aria-pressed', 'false');

    const svgNamespace = 'http://www.w3.org/2000/svg';
    const icon = document.createElementNS(svgNamespace, 'svg');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('width', '20');
    icon.setAttribute('height', '20');
    icon.setAttribute('fill', 'none');
    icon.setAttribute('stroke', 'currentColor');
    icon.setAttribute('stroke-width', '2');
    icon.setAttribute('stroke-linecap', 'round');
    icon.setAttribute('stroke-linejoin', 'round');
    icon.setAttribute('aria-hidden', 'true');
    icon.setAttribute('focusable', 'false');

    const eye = document.createElementNS(svgNamespace, 'path');
    eye.setAttribute('d', 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z');
    icon.append(eye);

    const pupil = document.createElementNS(svgNamespace, 'circle');
    pupil.setAttribute('cx', '12');
    pupil.setAttribute('cy', '12');
    pupil.setAttribute('r', '3');
    icon.append(pupil);

    const slash = document.createElementNS(svgNamespace, 'path');
    slash.setAttribute('d', 'M3 3l18 18');
    slash.hidden = true;
    icon.append(slash);

    toggle.append(icon);
    control.append(toggle);

    toggle.addEventListener('click', () => {
        const showing = input.type === 'password';
        input.type = showing ? 'text' : 'password';
        slash.hidden = !showing;
        toggle.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
        toggle.setAttribute('aria-pressed', String(showing));
    });
});
