const selectElements = (selector, root = document) => [...root.querySelectorAll(selector)];

function parseMarkup(html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    return [...template.content.children];
}

function changeElements(elements, change) {
    elements.forEach(change);
    return elements;
}

function readControlValue(element) {
    if (element instanceof HTMLSelectElement && element.multiple) {
        return [...element.selectedOptions]
            .filter(option => !option.disabled && !option.closest('optgroup')?.disabled)
            .map(option => option.value);
    }
    return element?.value;
}

function setControlValue(elements, value) {
    return changeElements(elements, element => {
        if (element instanceof HTMLSelectElement && element.multiple) {
            const values = Array.isArray(value) ? value.map(String) : [String(value)];
            for (const option of element.options) {
                option.selected = values.includes(option.value);
            }
        } else {
            element.value = value;
        }
    });
}

function setAttributes(elements, attributes) {
    return changeElements(elements, element => {
        for (const [name, value] of Object.entries(attributes)) {
            element.setAttribute(name, value);
        }
    });
}

function fixtureContent(...items) {
    return items.flatMap(item => {
        if (typeof item !== 'string') {
            return item;
        }
        const template = document.createElement('template');
        template.innerHTML = item;
        return [...template.content.childNodes];
    });
}

function placeElements(elements, target, prepend = false) {
    const parent = typeof target === 'string' ? document.querySelector(target)
        : Array.isArray(target) ? target[0] : target;
    if (prepend) {
        parent.prepend(...elements);
    } else {
        parent.append(...elements);
    }
    return elements;
}
