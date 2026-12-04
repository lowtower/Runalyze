export function initializeRegistrationTimezone(root = document) {
    const fields = root.querySelectorAll('input[type="hidden"][data-registration-timezone]');
    if (fields.length === 0) {
        return;
    }

    let timezone;
    try {
        timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    } catch {
        return;
    }

    if (typeof timezone !== 'string' || timezone === '') {
        return;
    }

    for (const field of fields) {
        if (field.value === '') {
            field.value = timezone;
        }
    }
}
