const svgNamespace = 'http://www.w3.org/2000/svg';

export function bestResultAnnotationLayout(x, y, width) {
    const below = y < 65;
    const dx = x < width / 2 ? 0.1 : -0.1;
    const dy = below ? 30 : -30;
    return {
        dx, dy,
        anchor: dx > 0 ? 'start' : 'end',
        textX: dx > 0 ? dx + 4 : dx - 4,
        titleY: dy + (below ? 12 : -16),
        labelY: dy + (below ? 26 : -2)
    };
}

export function drawBestResultAnnotation(parent, { x, y, width, title, label }) {
    const layout = bestResultAnnotationLayout(x, y, width);
    const color = 'var(--color-chart-2)';
    const append = (container, tag, attributes, text) => {
        const element = parent.ownerDocument.createElementNS(svgNamespace, tag);
        for (const [name, value] of Object.entries(attributes)) {
            element.setAttribute(name, String(value));
        }
        if (text !== undefined) {
            element.textContent = text;
        }
        container.appendChild(element);
        return element;
    };

    const group = append(parent, 'g', {
        class: 'annotation-group',
        'pointer-events': 'none'
    });
    const annotation = append(group, 'g', {
        class: 'annotation',
        transform: `translate(${x},${y})`
    });
    const subject = append(annotation, 'g', { class: 'annotation-subject' });
    append(subject, 'path', {
        d: `M${-x},0L${width - x},0`, stroke: color, fill: 'none'
    });
    const connector = append(annotation, 'g', { class: 'annotation-connector' });
    append(connector, 'path', {
        d: `M0,0L${layout.dx},${layout.dy}`, stroke: color, fill: 'none'
    });
    append(connector, 'circle', { class: 'connector-dot', cx: 0, cy: 0, r: 3, fill: color });
    const note = append(annotation, 'g', {
        class: 'annotation-note', fill: 'var(--color-base-content)', 'font-size': 11,
        'text-anchor': layout.anchor
    });
    append(note, 'text', {
        class: 'annotation-note-title', x: layout.textX, y: layout.titleY, 'font-weight': 'bold'
    }, title);
    append(note, 'text', {
        class: 'annotation-note-label', x: layout.textX, y: layout.labelY
    }, label);
    return group;
}
