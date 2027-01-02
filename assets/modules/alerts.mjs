const variants = {
    error: { className: 'd-alert-error', icon: 'fa-circle-exclamation' },
    success: { className: 'd-alert-success', icon: 'fa-circle-check' }
};

export function createAlert(document, type, message) {
    const { className, icon } = variants[type];
    const alert = document.createElement('div');
    alert.className = 'd-alert d-alert-soft text-[1em] ' + className;
    alert.setAttribute('role', type === 'error' ? 'alert' : 'status');
    const symbol = document.createElement('i');
    symbol.className = 'fa ' + icon;
    symbol.setAttribute('aria-hidden', 'true');
    const body = document.createElement('div');
    body.className = 'min-w-0 wrap-anywhere';
    body.textContent = message;
    alert.append(symbol, body);
    return alert;
}
