/**
 * Folder comparison: summary, file table, filters, selection, copying and
 * downloading online-only cloud files.
 */
import {apiRequest} from './api.js';
import {closeDiff, openDiff} from './diff-viewer.js';
import {printFolderReport} from './report.js';
import {isCopyable, state} from './state.js';
import {$, el, emptyRow, formatDate, formatSize, showFailures, showMessage} from './utils.js';

const STATUSES = ['same', 'different', 'missing', 'extra', 'offline'];

/** Last folder comparison, for the printable report. */
let lastComparison = null;

export function initComparison() {
    $('compareBtn').addEventListener('click', () => compareFolders());
    $('printFolderBtn').addEventListener('click', () => { if (lastComparison) printFolderReport(lastComparison); });
    $('copyBtn').addEventListener('click', copySelected);
    $('hydrateBtn').addEventListener('click', downloadOnlineOnly);
    $('selectAll').addEventListener('change', event => selectAll(event.target.checked));
    $('search').addEventListener('input', renderTable);
    document.querySelectorAll('[data-filter]').forEach(element =>
        element.addEventListener('click', () => setFilter(element.dataset.filter)));
}

export function setCompareEnabled(enabled) {
    $('compareBtn').disabled = !enabled;
}

/* ---------- Compare ---------- */

export async function compareFolders({keepMessage = false} = {}) {
    const button = $('compareBtn');
    button.disabled = true;
    button.textContent = 'Comparing…';
    $('copyBtn').disabled = true;

    try {
        const data = await apiRequest('compare.php');
        lastComparison = data;
        $('printFolderBtn').disabled = false;
        state.rows = data.files;
        state.selected = new Set(data.files.filter(isCopyable).map(file => file.path));

        renderSummary(data);
        renderTable();
        renderFolders(data.folders);

        if (!keepMessage) {
            const {summary, stats} = data;
            const changes = summary.different + summary.missing + summary.extra + summary.offline;
            showMessage(changes === 0
                ? `Folders are in sync: ${summary.same} identical file(s). (${stats.elapsed_ms} ms)`
                : `Comparison completed in ${stats.elapsed_ms} ms. ${changes} file(s) need review.`);
            showFailures([]);
        }
    } catch (error) {
        showMessage(error.message, 'error');
    } finally {
        button.disabled = false;
        button.textContent = '↻ Compare folders';
    }
}

/** Clear results after a source changed. */
export function resetComparison(message) {
    lastComparison = null;
    $('printFolderBtn').disabled = true;
    state.rows = [];
    state.selected.clear();
    closeDiff();
    $('summary').hidden = true;
    $('offlineNotice').hidden = true;
    showFailures([]);
    $('results').replaceChildren(emptyRow('Sources changed. Click “Compare folders” to compare.'));
    $('folderResults').querySelectorAll('p').forEach(p => p.remove());
    updateSelectionState();
    showMessage(message);
}

function renderSummary({summary, stats}) {
    $('summary').hidden = false;
    for (const status of STATUSES) {
        $(status + 'Count').textContent = summary[status] ?? 0;
    }
    const offline = summary.offline ?? 0;
    $('offlineTile').hidden = offline === 0;
    $('offlineNotice').hidden = offline === 0;
    $('offlineText').textContent =
        `${offline} file(s) (${formatSize(stats.offline_bytes)}) are online-only and were not compared.`;
}

function renderFolders(folders) {
    const describe = (label, items) => el('p', {
        className: items.length ? 'folder-warning' : '',
        textContent: `${label}: ` + (items.length ? items.join(', ') : 'None'),
    });
    $('folderResults').replaceChildren(
        el('h2', {textContent: 'Folder structure'}),
        describe('Missing folders in destination', folders.missing),
        describe('Extra folders in destination', folders.extra),
        ...[['MASTER', folders.unreadable?.source], ['CUSTOMER', folders.unreadable?.destination]]
            .filter(([, items]) => items?.length)
            .map(([side, items]) => el('p', {className: 'folder-warning',
                textContent: `⚠ ${side} folders that could not be opened (their files were not compared): ${items.join(', ')}`})),
    );
}

/* ---------- Table ---------- */

function setFilter(filter) {
    state.filter = filter;
    renderTable();
}

function visibleFiles() {
    const query = $('search').value.trim().toLowerCase();
    return state.rows.filter(file => {
        if (state.filter === 'changes' && file.status === 'same') return false;
        if (!['all', 'changes'].includes(state.filter) && file.status !== state.filter) return false;
        return !query || file.path.toLowerCase().includes(query);
    });
}

function renderTable() {
    document.querySelectorAll('.chip').forEach(chip =>
        chip.classList.toggle('active', chip.dataset.filter === state.filter));

    const tbody = $('results');
    if (!state.rows.length) {
        tbody.replaceChildren(emptyRow('No files found.'));
    } else {
        const rows = visibleFiles().map(fileRow);
        tbody.replaceChildren(...(rows.length ? rows : [emptyRow('No files match the current filter.')]));
    }
    updateSelectionState();
}

function fileRow(file) {
    const selectCell = el('td');
    if (isCopyable(file)) {
        const checkbox = el('input', {
            type: 'checkbox',
            className: 'file-select',
            checked: state.selected.has(file.path),
        });
        checkbox.setAttribute('aria-label', 'Select ' + file.path);
        checkbox.addEventListener('change', () => {
            checkbox.checked ? state.selected.add(file.path) : state.selected.delete(file.path);
            updateSelectionState();
        });
        selectCell.append(checkbox);
    }

    const badge = el('span', {
        className: 'badge ' + file.status,
        textContent: file.status === 'offline' ? 'ONLINE-ONLY' : file.status.toUpperCase(),
    });
    if (file.status === 'offline') {
        badge.title = 'Not downloaded from the cloud yet: ' +
            [file.source_offline && 'MASTER', file.destination_offline && 'CUSTOMER'].filter(Boolean).join(' + ');
    }
    const statusCell = el('td', {}, badge);
    if (file.status === 'different') {
        const viewButton = el('button', {className: 'btn-small', textContent: 'View diff'});
        viewButton.addEventListener('click', () => openDiff(file.path));
        statusCell.append(viewButton);
    }

    return el('tr', {className: 'row-' + file.status},
        selectCell,
        el('td', {className: 'path-cell', textContent: file.path}),
        el('td', {textContent: formatSize(file.source_size), title: formatDate(file.source_modified)}),
        el('td', {textContent: formatSize(file.destination_size), title: formatDate(file.destination_modified)}),
        statusCell,
    );
}

/* ---------- Selection ---------- */

function selectAll(checked) {
    state.rows.filter(isCopyable).forEach(file =>
        checked ? state.selected.add(file.path) : state.selected.delete(file.path));
    renderTable();
}

function updateSelectionState() {
    const copyable = state.rows.filter(isCopyable);
    const count = copyable.filter(file => state.selected.has(file.path)).length;

    const selectAllBox = $('selectAll');
    selectAllBox.checked = copyable.length > 0 && count === copyable.length;
    selectAllBox.indeterminate = count > 0 && count < copyable.length;
    selectAllBox.disabled = copyable.length === 0;

    const button = $('copyBtn');
    button.disabled = count === 0;
    button.textContent = count ? `Copy ${count} selected file(s)` : 'Copy selected files';
}

/* ---------- Copy ---------- */

const COPY_BATCH = 500;

/** Copy files after confirmation. Resolves true when every file was copied. */
export async function copyFiles(paths, confirmText) {
    if (!confirm(confirmText)) return false;
    try {
        // roots_id: the server refuses the copy if the folders changed since this comparison.
        const result = {copied: [], failed: []};
        for (let i = 0; i < paths.length; i += COPY_BATCH) { // the server accepts max_copy_files (default 1000) per request
            const part = await apiRequest('copy.php', {files: paths.slice(i, i + COPY_BATCH), roots_id: lastComparison?.roots_id || ''});
            result.copied.push(...part.copied);
            result.failed.push(...part.failed);
        }
        result.message = `${result.copied.length} file(s) copied successfully.`;
        if (result.failed.length) {
            showMessage(`${result.message} ${result.failed.length} file(s) failed:`, 'error');
        } else {
            showMessage(result.message + (state.sources.customer?.temporary
                ? ' CUSTOMER is an uploaded copy — use “Download CUSTOMER (.zip)” to get the updated folder.'
                : ''));
        }
        showFailures(result.failed);
        await compareFolders({keepMessage: true});
        return result.failed.length === 0;
    } catch (error) {
        showMessage(error.message, 'error');
        return false;
    }
}

export function copySingleFile(path) {
    return copyFiles([path], `Replace the CUSTOMER version of\n${path}\nwith the complete MASTER version?`);
}

async function copySelected() {
    const selected = state.rows.filter(file => isCopyable(file) && state.selected.has(file.path));
    if (!selected.length) {
        showMessage('Select at least one missing or different file.', 'error');
        return;
    }
    const overwrite = selected.filter(file => file.status === 'different').length;

    const button = $('copyBtn');
    button.disabled = true;
    button.textContent = 'Copying…';
    await copyFiles(selected.map(file => file.path),
        `Copy ${selected.length} file(s) from MASTER to CUSTOMER?` +
        (overwrite ? `\n\n${overwrite} existing CUSTOMER file(s) will be overwritten.` : ''));
    updateSelectionState();
}

/* ---------- Online-only cloud files ---------- */

async function downloadOnlineOnly() {
    const button = $('hydrateBtn');
    const label = button.textContent;
    button.disabled = true;
    setCompareEnabled(false);
    button.textContent = 'Downloading from the cloud… this can take a while';

    try {
        const {hydration} = await apiRequest('source.php', {action: 'hydrate'});
        showFailures(hydration.failed);
        await compareFolders({keepMessage: true});
        const failed = hydration.failed.length;
        showMessage(`Downloaded ${hydration.downloaded} of ${hydration.requested} online-only file(s).` +
            (failed ? ` ${failed} failed (is the Dropbox/OneDrive app running and signed in?):` : ''),
            failed ? 'error' : 'success');
    } catch (error) {
        showMessage(error.message, 'error');
    } finally {
        button.disabled = false;
        button.textContent = label;
        setCompareEnabled(true);
    }
}
