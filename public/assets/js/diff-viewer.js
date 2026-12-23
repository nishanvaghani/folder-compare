/**
 * Diff viewer panel. One renderer per result type returned by api/diff.php:
 *   excel   – cell-by-cell table
 *   text    – unified line diff (also used for text extracted from PDF/Word/RTF)
 *   archive – ZIP entries added / removed / changed
 *   image   – side-by-side images + pixel-difference overlay
 *   binary  – embedded text diff + hex view of differing bytes (any other format)
 */
import {apiRequest} from './api.js';
import {renderExcel} from './excel-view.js';
import {printFileReport} from './report.js';
import {state} from './state.js';
import {$, el, formatDate, formatSize} from './utils.js';

let currentFile = null;
/** What is on screen, for the printable report: {result, meta}. */
let shown = null;

/** @param {{onCopy: (path: string) => Promise<boolean>}} options */
export function initDiffViewer({onCopy}) {
    $('closeDiffBtn').addEventListener('click', closeDiff);
    $('printDiffBtn').addEventListener('click', () => { if (shown) printFileReport(shown.result, shown.meta, shown.context, true); });
    $('copyDiffFile').addEventListener('click', async () => {
        if (currentFile && await onCopy(currentFile)) closeDiff();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !$('diffViewer').hidden) closeDiff();
    });
}

export function closeDiff() {
    $('diffViewer').hidden = true;
    currentFile = null;
}

/** How image previews are loaded; differs between folder and single-file mode. */
const folderPreview = (side, path) => 'api/file.php?' + new URLSearchParams({side, path, token: state.csrf});
const selectedFilePreview = side => 'api/file.php?' + new URLSearchParams({side, mode: 'selected', token: state.csrf});
let previewUrl = folderPreview;

/** Folder mode: load and show the differences of one file of the compared folders. */
export async function openDiff(file) {
    currentFile = file;
    previewUrl = folderPreview;
    showLoading(file, {allowCopy: true});
    try {
        const result = await apiRequest('diff.php', {file});
        if (currentFile === file) renderResult(result, folderFileMeta(file)); // ignore if another file was opened meanwhile
    } catch (error) {
        if (currentFile === file) showError(error.message);
    }
}

/** Single-file mode: show a result from api/files.php. */
export function showFileDiff(result) {
    currentFile = null;
    previewUrl = selectedFilePreview;
    showLoading(result.file, {allowCopy: false});
    const side = info => ({name: info?.name || '', location: info?.path || info?.label || '', size: info?.size});
    renderResult(result, {master: side(state.files.master), customer: side(state.files.customer)});
}

/**
 * History: show a result saved earlier. The files themselves may no longer exist, so
 * copying is off and image previews are replaced by a note.
 */
export function showSavedDiff(title, result, meta, context) {
    currentFile = null;
    previewUrl = null;
    showLoading(title, {allowCopy: false});
    renderResult(result, meta, context);
}

/** Report header data for a file of the compared folders. */
function folderFileMeta(file) {
    const row = state.rows.find(r => r.path === file) || {};
    const folder = side => state.sources?.[side]?.path || state.sources?.[side]?.label || '';
    return {
        master: {name: file, location: folder('master'), size: row.source_size, modified: row.source_modified},
        customer: {name: file, location: folder('customer'), size: row.destination_size, modified: row.destination_modified},
    };
}

export function showLoading(title, {allowCopy}) {
    const viewer = $('diffViewer');
    viewer.hidden = false;
    $('diffFileName').textContent = title;
    $('diffSummary').textContent = '';
    $('copyDiffFile').hidden = !allowCopy;
    shown = null;
    $('printDiffBtn').disabled = true;
    setLegendVisible(false);
    $('diffContent').replaceChildren(note('Loading differences…'));
    viewer.scrollIntoView({behavior: 'smooth', block: 'start'});
}

export function showError(message) {
    $('diffViewer').hidden = false;
    $('diffContent').replaceChildren(el('p', {className: 'diff-note', textContent: message}));
}

function renderResult(result, meta, context = null) {
    shown = {result, meta, context};
    $('printDiffBtn').disabled = false;
    const content = $('diffContent');
    content.replaceChildren();
    content.classList.toggle('is-excel', result.type === 'excel');

    const renderers = {
        excel: renderExcel, text: renderText, archive: renderArchive,
        image: renderImage, binary: renderBinary, identical: renderIdentical,
    };
    (renderers[result.type] || renderBinary)(result, content);

    const notices = [];
    if (result.notice) notices.push(result.notice);
    if (result.legacy_format) {
        notices.push('One of the workbooks is in the old Excel 2.x–4.0 format, which stores no formula text: ' +
            'formulas are compared by their saved results.');
    }
    if (notices.length) content.prepend(el('p', {className: 'diff-notice', textContent: notices.join(' ')}));
}

function renderIdentical(result, content) {
    $('diffSummary').textContent = `Identical files · ${formatSize(result.source_size)}`;
    content.append(note(`✔ The two files are byte-for-byte identical.\nSHA-256: ${result.source_hash}`));
}

/* ---------- helpers ---------- */

function setLegendVisible(visible) {
    document.querySelector('.diff-legend').hidden = !visible;
}

function note(text) {
    return el('p', {className: 'diff-note', textContent: text});
}

function heading(text) {
    return el('h3', {textContent: text});
}

function table(headers, rows, className = 'excel-diff-table') {
    const head = el('tr', {}, ...headers.map(label => el('th', {textContent: label})));
    return el('div', {className: 'excel-table-wrap'},
        el('table', {className}, el('thead', {}, head), el('tbody', {}, ...rows)));
}

/** Render unified diff text as coloured lines; returns {added, removed}. */
function appendDiffLines(container, diff) {
    let added = 0;
    let removed = 0;
    for (const line of diff.replace(/\n$/, '').split('\n')) {
        let kind = 'normal';
        if (line.startsWith('+++') || line.startsWith('---')) kind = 'file-header';
        else if (line.startsWith('+')) { kind = 'added'; added++; }
        else if (line.startsWith('-')) { kind = 'removed'; removed++; }
        else if (line.startsWith('@@')) kind = 'hunk';
        container.append(el('div', {className: 'diff-line ' + kind, textContent: line || ' '}));
    }
    return {added, removed};
}

/* ---------- text ---------- */

function renderText(result, content) {
    setLegendVisible(true);
    const notes = [];
    if (result.line_endings_differ) notes.push('Line endings differ (CRLF vs LF); they are ignored below.');
    if (result.encoding && result.encoding !== 'UTF-8') notes.push('Encoding: ' + result.encoding + '.');

    if (!result.diff) {
        $('diffSummary').textContent = 'No text differences' + (notes.length ? ' · ' + notes.join(' ') : '.');
        content.append(note('The compared text is identical; the files differ only in line endings, formatting, ' +
            'images or metadata.'));
        return;
    }
    const {added, removed} = appendDiffLines(content, result.diff);
    $('diffSummary').textContent =
        `${added} added line(s) · ${removed} removed line(s)` + (notes.length ? ' · ' + notes.join(' ') : '');
}

/* ---------- excel: see excel-view.js ---------- */

/* ---------- archive ---------- */

const ARCHIVE_STATUS = {
    changed: ['Changed', 'excel-changed'],
    added: ['Added in CUSTOMER', 'excel-added'],
    removed: ['Removed from CUSTOMER', 'excel-removed'],
};

function renderArchive(result, content) {
    const c = result.counts;
    $('diffSummary').textContent =
        `Archive contents: ${c.changed} changed · ${c.added} added in CUSTOMER · ${c.removed} removed from CUSTOMER · ${c.same} identical`;

    if (!result.entries.length) {
        content.append(note('Every file inside the archive is identical; only the archive packaging differs.'));
        return;
    }
    const rows = result.entries.map(entry => {
        const [label, className] = ARCHIVE_STATUS[entry.status];
        return el('tr', {className},
            el('td', {className: 'excel-value', textContent: entry.name}),
            el('td', {textContent: label}),
            el('td', {textContent: formatSize(entry.master_size), title: formatDate(entry.master_modified)}),
            el('td', {textContent: formatSize(entry.customer_size), title: formatDate(entry.customer_modified)}),
        );
    });
    content.append(heading('Files inside the archive'), table(['File in archive', 'Status', 'MASTER size', 'CUSTOMER size'], rows));
    if (result.truncated) content.append(note('Only the first rows are shown.'));
}

/* ---------- image ---------- */

function renderImage(result, content) {
    const {master, customer} = result;
    const dims = info => `${info.width} × ${info.height}px · ${formatSize(info.size)}`;
    $('diffSummary').textContent = `MASTER ${dims(master)} · CUSTOMER ${dims(customer)}` +
        (master.width !== customer.width || master.height !== customer.height ? ' · dimensions differ' : '');
    if (!previewUrl) {
        content.append(note('Saved from History: image sizes are shown above. Images themselves are not stored; ' +
            'use “Compare again” to see them side by side.'));
        return;
    }

    const figure = (label, side) => el('figure', {className: 'image-figure'},
        el('figcaption', {textContent: label}),
        el('img', {src: previewUrl(side, result.file), alt: `${label} version`}));
    const diffCanvas = el('canvas', {className: 'image-diff-canvas'});
    const diffInfo = el('figcaption', {textContent: 'Differences (computing…)'});

    content.append(el('div', {className: 'image-compare'},
        figure('MASTER', 'master'),
        figure('CUSTOMER', 'customer'),
        el('figure', {className: 'image-figure'}, diffInfo, diffCanvas)));

    computePixelDiff(result.file, diffCanvas, diffInfo);
}

function loadImage(src) {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = () => reject(new Error('Image could not be displayed by the browser.'));
        image.src = src;
    });
}

/** Draw CUSTOMER faded and paint every differing pixel red. */
async function computePixelDiff(path, canvas, caption) {
    try {
        const [a, b] = await Promise.all([loadImage(previewUrl('master', path)), loadImage(previewUrl('customer', path))]);
        const width = Math.max(a.naturalWidth, b.naturalWidth);
        const height = Math.max(a.naturalHeight, b.naturalHeight);
        const pixels = img => {
            const c = document.createElement('canvas');
            c.width = width;
            c.height = height;
            const ctx = c.getContext('2d');
            ctx.drawImage(img, 0, 0);
            return ctx.getImageData(0, 0, width, height).data;
        };
        const pa = pixels(a);
        const pb = pixels(b);

        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        const out = ctx.createImageData(width, height);
        let changed = 0;
        for (let i = 0; i < pa.length; i += 4) {
            const delta = Math.abs(pa[i] - pb[i]) + Math.abs(pa[i + 1] - pb[i + 1]) +
                Math.abs(pa[i + 2] - pb[i + 2]) + Math.abs(pa[i + 3] - pb[i + 3]);
            if (delta > 24) {
                changed++;
                out.data.set([230, 30, 30, 255], i);
            } else {
                const grey = (pb[i] + pb[i + 1] + pb[i + 2]) / 3;
                out.data.set([grey, grey, grey, 70], i);
            }
        }
        ctx.putImageData(out, 0, 0);
        const percent = (changed / (width * height) * 100).toFixed(2);
        caption.textContent = changed ? `Differences: ${changed.toLocaleString()} pixels (${percent}%) in red`
            : 'No visible pixel differences (only metadata/compression differs)';
    } catch (error) {
        caption.textContent = error.message;
    }
}

/* ---------- binary / any format ---------- */

function renderBinary(result, content) {
    const hex = result.hex || {rows: [], differing_rows: 0};
    $('diffSummary').textContent =
        `MASTER: ${formatSize(result.source_size)} · CUSTOMER: ${formatSize(result.destination_size)} · ` +
        `${hex.differing_rows.toLocaleString()} differing 16-byte block(s)`;

    if (result.strings_diff) {
        setLegendVisible(true);
        content.append(heading('Readable text inside the files'));
        const box = el('div', {className: 'diff-subcontent'});
        appendDiffLines(box, result.strings_diff);
        content.append(box);
    } else if (result.strings_diff === '') {
        content.append(note('The readable text inside both files is identical.'));
    }

    if (hex.rows.length) {
        content.append(heading('Byte differences (hex)'));
        const rows = hex.rows.map(row => el('tr', {},
            el('td', {className: 'excel-cell-ref', textContent: '0x' + row.offset.toString(16).padStart(8, '0')}),
            el('td', {className: 'hex-cell'}, ...hexSpans(row.master, row.customer)),
            el('td', {className: 'hex-cell'}, ...hexSpans(row.customer, row.master)),
        ));
        content.append(table(['Offset', 'MASTER bytes', 'CUSTOMER bytes'], rows, 'excel-diff-table hex-table'));
        if (hex.truncated) content.append(note(`Showing the first ${hex.rows.length} of ${hex.differing_rows} differing blocks.`));
    }

    content.append(el('pre', {className: 'diff-note',
        textContent: `MASTER   SHA-256: ${result.source_hash}\nCUSTOMER SHA-256: ${result.destination_hash}`}));
}

/** Hex bytes of `own`, highlighting bytes that differ from `other`. */
function hexSpans(own, other) {
    const spans = [];
    for (let i = 0; i < own.length; i += 2) {
        const byte = own.substr(i, 2);
        spans.push(el('span', {className: byte === other.substr(i, 2) ? '' : 'hex-diff', textContent: byte + ' '}));
    }
    return spans.length ? spans : [el('span', {className: 'hex-diff', textContent: '(end of file)'})];
}
