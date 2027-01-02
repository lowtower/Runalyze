const failedCharts = new WeakMap();

export function showChartError(element) {
    if (failedCharts.has(element)) {
        return;
    }

    failedCharts.set(element, {
        height: element.style.height,
        role: element.getAttribute('role'),
        label: element.getAttribute('aria-label')
    });
    element.classList.remove('loading');
    element.style.height = 'auto';
    element.setAttribute('role', 'alert');
    element.removeAttribute('aria-label');
    element.textContent = element.dataset.runalyzeChartError || 'There is an unknown problem with this plot.';
}

export function clearChartError(element) {
    const original = failedCharts.get(element);
    if (!original) {
        return;
    }

    failedCharts.delete(element);
    element.replaceChildren();
    element.style.height = original.height;
    for (const [name, value] of [['role', original.role], ['aria-label', original.label]]) {
        if (value === null) {
            element.removeAttribute(name);
        } else {
            element.setAttribute(name, value);
        }
    }
}

export function reportChartError(error, element) {
    showChartError(element);
    console.error(error);
}
