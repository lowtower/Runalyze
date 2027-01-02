import { summarizeBoxplot } from './distribution.mjs';

export function createBoxplotSpecification(groups, formatter, labels) {
    if (!Array.isArray(groups)) {
        throw new TypeError('Boxplots require a list of groups');
    }
    const rows = groups.map(group => {
        if (typeof group.label !== 'string' || !Array.isArray(group.data)) {
            throw new TypeError('Invalid boxplot group');
        }
        return { label: group.label, summary: summarizeBoxplot(group.data) };
    });
    if (!rows.some(row => row.summary !== null)) {
        return null;
    }
    return { kind: 'boxplot', rows, formatter, labels };
}
