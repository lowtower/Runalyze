const ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

/**
 * Titles may contain em, strong, b, i and br without attributes.
 * Everything else is escaped and shown as literal text.
 */
export function formatTooltipContent(title) {
    return title
        .replace(/[&<>"']/g, character => ESCAPES[character])
        .replace(/&lt;(\/?(?:em|strong|b|i)|br\s*\/?)&gt;/gi, '<$1>');
}
