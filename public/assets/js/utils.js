/**
 * Small DOM and formatting helpers.
 */

export const $ = id => document.getElementById(id);

export function formatSize(bytes) {
    if (bytes === null || bytes === undefined) return '—';
    if (bytes < 1024) return bytes + ' B';
    const units = ['KB', 'MB', 'GB', 'TB'];
    let size = bytes / 1024;
    let index = 0;
    while (size >= 1024 && index < units.length - 1) {
        size /= 1024;
        index++;
    }
    return size.toFixed(2) + ' ' + units[index];
}

export function formatDate(seconds) {
    return seconds ? new Date(seconds * 1000).toLocaleString() : '';
}

/** Create an element: el('td', {className: 'x', textContent: 'y'}, child1, child2) */
export function el(tag, props = {}, ...children) {
    const element = Object.assign(document.createElement(tag), props);
    element.append(...children);
    return element;
}

export function showMessage(message, type = 'success') {
    const element = $('message');
    element.textContent = message;
    element.className = 'message ' + type;
}

/** List per-file errors under the message bar. */
export function showFailures(failed = []) {
    const list = $('failures');
    list.replaceChildren(...failed.map(item => el('li', {}, el('strong', {textContent: item.file}), ' — ' + item.error)));
    list.hidden = failed.length === 0;
}

export function emptyRow(text, colSpan = 5) {
    return el('tr', {}, el('td', {colSpan, className: 'empty', textContent: text}));
}
