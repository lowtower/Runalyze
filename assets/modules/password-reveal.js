export function initializePasswordReveal(root = document) {
    for (const control of root.querySelectorAll('[data-password-reveal]')) {
        const input = root.getElementById(control.dataset.passwordReveal);
        if (!(input instanceof HTMLInputElement) || input.type !== 'password') {
            continue;
        }

        control.hidden = false;
        const reveal = () => { input.type = 'text'; };
        const conceal = () => { input.type = 'password'; };

        control.addEventListener('pointerdown', event => {
            if (event.isPrimary && event.button === 0) {
                reveal();
            }
        });
        control.addEventListener('pointerleave', conceal);
        control.addEventListener('pointercancel', conceal);
        control.addEventListener('blur', conceal);
        window.addEventListener('pointerup', conceal);
        window.addEventListener('pointercancel', conceal);
        window.addEventListener('blur', conceal);

        control.addEventListener('keydown', event => {
            if (event.key === ' ' || event.key === 'Enter') {
                event.preventDefault();
                reveal();
            }
        });
        control.addEventListener('keyup', event => {
            if (event.key === ' ' || event.key === 'Enter') {
                event.preventDefault();
                conceal();
            }
        });
    }
}
