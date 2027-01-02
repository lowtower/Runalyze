export function observeElements(root, attribute, update, Observer) {
    const selector = '[' + attribute + ']';
    const observer = new Observer(records => {
        // A move can report the same element as both removed and added.
        const changed = new Set();
        for (const record of records) {
            if (record.type === 'attributes') {
                changed.add(record.target);
                continue;
            }

            for (const node of [...record.addedNodes, ...record.removedNodes]) {
                if (node.nodeType !== 1) continue;
                if (node.matches(selector)) changed.add(node);
                if (node.childElementCount) {
                    for (const element of node.querySelectorAll(selector)) changed.add(element);
                }
            }
        }
        changed.forEach(update);
    });
    observer.observe(root, { childList: true, subtree: true, attributeFilter: [attribute] });
    return observer;
}
