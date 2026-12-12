/**
 * History tab: every comparison is saved automatically on the server (api/history.php).
 *
 *   list    – newest first, search (file, folder, person, note) and Folders / Files filter
 *   detail  – what was compared, by whom and when, the saved result, files opened,
 *             files copied, a note; View / Print report / Compare again / Delete
 */
import {apiRequest} from './api.js';
import {showSavedDiff} from './diff-viewer.js';
import {printFileReport, printFolderReport} from './report.js';
import {state} from './state.js';
import {$, el, formatSize} from './utils.js';

const PAGE = 50;
const SOURCE_TYPES = {default: 'Configured folder', path: 'Local path', upload: 'Uploaded', url: 'Downloaded from URL'};

let filter = '';
let shownCount = 0;
let searchTimer = null;
let current = null;  // entry open in the detail panel
let actions = {};

/**
 * @param {{showMode: (mode: string) => void,
 *          compareFolders: (sources: object) => Promise<void>,
 *          compareFiles: (master: string, customer: string) => Promise<void>}} options
 */
export function initHistory(options) {
    actions = options;
    $('historySearch').addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => loadHistory(), 250);
    });
    document.querySelectorAll('[data-history-filter]').forEach(chip => chip.addEventListener('click', () => {
        filter = chip.dataset.historyFilter;
        document.querySelectorAll('[data-history-filter]').forEach(c => c.classList.toggle('active', c === chip));
        loadHistory();
    }));
    $('historyMore').addEventListener('click', () => loadHistory({append: true}));
    $('historyRefresh').addEventListener('click', () => loadHistory());
    $('historyBack').addEventListener('click', closeDetail);
}

/** (Re)load the list. */
export async function loadHistory({append = false} = {}) {
    const offset = append ? shownCount : 0;
    if (!append) setListMessage('Loading…');
    try {
        const data = await apiRequest('history.php', {
            action: 'list', query: $('historySearch').value.trim(), type: filter, limit: PAGE, offset,
        });
        const rows = data.items.map(listRow);
        if (append) $('historyRows').append(...rows);
        else $('historyRows').replaceChildren(...rows);
        shownCount = offset + data.items.length;
        if (!shownCount) setListMessage($('historySearch').value || filter
            ? 'Nothing found. Try another search.'
            : 'No comparisons yet. Every folder or file comparison is saved here automatically.');
        $('historyCount').textContent = data.total ? `${data.total} saved comparison(s)` : '';
        $('historyMore').hidden = shownCount >= data.total;
    } catch (error) {
        setListMessage(error.message);
    }
}

function setListMessage(text) {
    $('historyRows').replaceChildren(el('tr', {}, el('td', {colSpan: 5, className: 'empty', textContent: text})));
    $('historyMore').hidden = true;
}

/* ---------- list ---------- */

function listRow(item) {
    const what = el('td', {className: 'history-what'},
        el('strong', {textContent: item.title || '(untitled)'}),
        el('div', {className: 'muted small history-paths', textContent: `${locationText(item.master)}  ⇄  ${locationText(item.customer)}`,
            title: `MASTER: ${locationText(item.master)}\nCUSTOMER: ${locationText(item.customer)}`}));
    if (item.note) what.append(el('div', {className: 'history-note-preview', textContent: '📝 ' + item.note}));

    const extra = [];
    if (item.files_viewed) extra.push(`${item.files_viewed} file(s) opened`);
    if (item.files_copied) extra.push(`${item.files_copied} copied`);

    const row = el('tr', {className: 'history-row', tabIndex: 0, title: 'Open details'},
        el('td', {className: 'nowrap', textContent: dateText(item.created_at)}),
        el('td', {}, el('span', {className: 'history-type type-' + item.type, textContent: item.type === 'files' ? '📄 Files' : '📁 Folders'})),
        what,
        el('td', {}, summaryBadge(item.type, item.summary), extra.length ? el('div', {className: 'muted small', textContent: extra.join(' · ')}) : ''),
        el('td', {className: 'nowrap', textContent: item.user || '—', title: item.computer ? 'Computer: ' + item.computer : ''}),
    );
    const open = () => openDetail(item.id);
    row.addEventListener('click', open);
    row.addEventListener('keydown', e => { if (e.key === 'Enter') open(); });
    return row;
}

/** Short coloured result text for a saved summary. */
function summaryBadge(type, s = {}) {
    const [text, tone] = summaryText(type, s);
    return el('span', {className: 'history-badge ' + tone, textContent: text});
}

function summaryText(type, s = {}) {
    if (type === 'folders') {
        const changes = (s.different || 0) + (s.missing || 0) + (s.extra || 0);
        if (!changes && !s.offline) return [`In sync · ${s.same || 0} identical`, 'ok'];
        const parts = [];
        if (s.different) parts.push(`${s.different} different`);
        if (s.missing) parts.push(`${s.missing} missing`);
        if (s.extra) parts.push(`${s.extra} extra`);
        if (s.offline) parts.push(`${s.offline} online-only`);
        return [parts.join(' · '), s.different ? 'bad' : 'warn'];
    }
    switch (s.type) {
        case 'identical':
            return ['Identical files', 'ok'];
        case 'excel': {
            const l = s.levels || {};
            const r = s.rows || {};
            const important = (l.high || 0);
            const total = (r.changed || 0) + (r.added || 0) + (r.removed || 0);
            if (!total) return ['No cell changes', 'ok'];
            const parts = [];
            if (important) parts.push(`${important} important`);
            if (l.medium) parts.push(`${l.medium} to review`);
            if (l.low) parts.push(`${l.low} minor`);
            return [`Excel: ${parts.join(' · ') || total + ' row(s) changed'}`, important ? 'bad' : 'warn'];
        }
        case 'text':
            return [s.added || s.removed ? `+${s.added || 0} / −${s.removed || 0} lines` : 'No text changes', s.added || s.removed ? 'warn' : 'ok'];
        case 'archive': {
            const e = s.entries || {};
            return [`Archive: ${e.changed || 0} changed · ${e.added || 0} added · ${e.removed || 0} removed`, 'warn'];
        }
        case 'image':
            return ['Images differ', 'warn'];
        default:
            return ['Files differ', 'warn'];
    }
}

/* ---------- detail ---------- */

/** Open one entry; the URL becomes #history/<id> so the link can be shared or bookmarked. */
export async function openDetail(id) {
    try {
        const {entry} = await apiRequest('history.php', {action: 'get', id});
        current = entry;
        history.replaceState(null, '', '#history/' + entry.id);
        renderDetail(entry);
        $('historyList').hidden = true;
        $('historyDetail').hidden = false;
        $('historyDetail').scrollIntoView({behavior: 'smooth', block: 'start'});
    } catch (error) {
        alert(error.message);
        loadHistory();
    }
}

function closeDetail() {
    current = null;
    history.replaceState(null, '', '#history');
    $('historyDetail').hidden = true;
    $('historyList').hidden = false;
    $('diffViewer').hidden = true;
    loadHistory(); // shows a note saved in the detail view
}

function renderDetail(entry) {
    const isFolders = entry.type === 'folders';
    $('historyTitle').textContent = entry.title || '(untitled)';
    $('historyMeta').textContent = `${isFolders ? 'Folder' : 'File'} comparison · ${dateText(entry.created_at)}` +
        (entry.user ? ` · by ${entry.user}` : '') + (entry.computer ? ` on ${entry.computer}` : '');

    const body = $('historyBody');
    body.replaceChildren();

    // What was compared
    body.append(el('h3', {textContent: 'What was compared'}), sourcesTable(entry));

    // Result
    const [text, tone] = summaryText(entry.type, entry.summary);
    body.append(el('h3', {textContent: 'Result'}),
        el('p', {}, el('span', {className: 'history-badge ' + tone, textContent: text}),
            isFolders && entry.summary?.same ? el('span', {className: 'muted', textContent: `  ·  ${entry.summary.same} identical`}) : ''));
    if (!entry.result) {
        body.append(el('p', {className: 'muted', textContent:
            'The full result was too large to keep; only this summary is saved. Use “Compare again” to see the details.'}));
    }

    if (isFolders) {
        if (entry.result) body.append(changedFilesBlock(entry));
        body.append(viewedFilesBlock(entry), copiesBlock(entry));
    } else if (entry.result) {
        body.append(el('div', {className: 'toolbar'},
            button('🔍 View differences', () => viewFileEntry(entry)),
            button('🖨 Print report', () => printFileReport(entry.result, fileMeta(entry), context(entry)), 'btn-secondary')));
    }

    // Note
    const note = el('textarea', {id: 'historyNote', rows: 3, maxLength: 2000, value: entry.note || '',
        placeholder: 'e.g. Reviewed with customer – BAT701 change approved, ECO 123'});
    const saved = el('span', {className: 'muted small'});
    body.append(el('h3', {textContent: 'Note'}), note, el('div', {className: 'toolbar'},
        button('💾 Save note', async () => {
            try {
                await apiRequest('history.php', {action: 'note', id: entry.id, note: note.value});
                entry.note = note.value.trim();
                saved.textContent = 'Saved ✔';
            } catch (error) {
                saved.textContent = error.message;
            }
        }, 'btn-secondary'), saved));

    // Actions
    const again = button('↻ Compare again', () => compareAgain(entry));
    const reason = compareAgainBlocker(entry);
    if (reason) {
        again.disabled = true;
        again.title = reason;
    }
    const actionsBar = el('div', {className: 'toolbar history-actions'}, again);
    if (isFolders && entry.result) {
        actionsBar.append(button('🖨 Print folder report', () => printFolderReport(entry.result, entry.sources, context(entry)), 'btn-secondary'));
    }
    actionsBar.append(button('🗑 Delete', async () => {
        if (!confirm('Delete this history entry? This cannot be undone.')) return;
        try {
            await apiRequest('history.php', {action: 'delete', id: entry.id});
            closeDetail();
        } catch (error) {
            alert(error.message);
        }
    }, 'btn-danger'));
    body.append(actionsBar);
    if (reason) body.append(el('p', {className: 'muted small', textContent: reason}));
}

function sourcesTable(entry) {
    const isFolders = entry.type === 'folders';
    const row = (label, s) => {
        s = s || {};
        const where = s.path || s.label || '';
        return el('tr', {},
            el('th', {textContent: label}),
            el('td', {}, el('strong', {textContent: isFolders ? (lastPart(where) || '—') : (s.name || '—')}),
                el('div', {className: 'muted small folder-path-text', textContent: where})),
            el('td', {textContent: SOURCE_TYPES[s.type] || s.type || ''}),
            el('td', {textContent: s.size != null ? formatSize(s.size) : ''}));
    };
    return el('div', {className: 'table-wrap'}, el('table', {className: 'history-sources'},
        el('tbody', {},
            row(isFolders ? 'MASTER' : 'File A', entry.sources?.master),
            row(isFolders ? 'CUSTOMER' : 'File B', entry.sources?.customer))));
}

/** Folder entries: list of files that were not identical. */
function changedFilesBlock(entry) {
    const files = (entry.result.files || []).filter(f => f.status !== 'same');
    const wrap = el('div', {});
    wrap.append(el('h3', {textContent: `Files that need review (${files.length})`}));
    if (!files.length) {
        wrap.append(el('p', {className: 'muted', textContent: 'All files were identical.'}));
        return wrap;
    }
    const viewed = new Map((entry.files || []).map(f => [f.path, f]));
    const labels = {different: 'Different', missing: 'Missing in CUSTOMER', extra: 'Extra in CUSTOMER', offline: 'Online-only'};
    const rows = files.slice(0, 500).map(f => {
        const saved = viewed.get(f.path);
        return el('tr', {className: 'status-' + f.status},
            el('td', {className: 'path', textContent: f.path}),
            el('td', {textContent: labels[f.status] || f.status}),
            el('td', {}, saved?.result
                ? button('🔍 View', () => viewFolderFile(entry, saved), 'btn-secondary btn-small')
                : el('span', {className: 'muted small', textContent: f.status === 'different' ? 'not opened' : ''})));
    });
    wrap.append(el('div', {className: 'table-wrap history-files'}, el('table', {},
        el('thead', {}, el('tr', {}, el('th', {textContent: 'File'}), el('th', {textContent: 'Status'}), el('th', {textContent: 'Saved differences'}))),
        el('tbody', {}, ...rows))));
    if (files.length > 500) wrap.append(el('p', {className: 'muted small', textContent: `Showing 500 of ${files.length}.`}));
    return wrap;
}

/** Folder entries: files opened with "View diff". */
function viewedFilesBlock(entry) {
    const files = entry.files || [];
    const wrap = el('div', {}, el('h3', {textContent: `Files opened during review (${files.length})`}));
    if (!files.length) {
        wrap.append(el('p', {className: 'muted', textContent: 'No file differences were opened.'}));
        return wrap;
    }
    wrap.append(el('ul', {className: 'history-list'}, ...files.map(f => el('li', {},
        el('strong', {textContent: f.path}), ' ',
        summaryBadge('files', f.summary),
        el('span', {className: 'muted small', textContent: `  ${dateText(f.viewed_at)}${f.user ? ' · ' + f.user : ''}`}), ' ',
        f.result ? button('🔍 View', () => viewFolderFile(entry, f), 'btn-secondary btn-small') : '',
        f.result ? button('🖨 Print', () => printFileReport(f.result, folderFileMeta(entry, f), context(entry, f)), 'btn-secondary btn-small') : '',
    ))));
    return wrap;
}

/** Folder entries: copy actions. */
function copiesBlock(entry) {
    const copies = entry.copies || [];
    const wrap = el('div', {}, el('h3', {textContent: `Files copied MASTER → CUSTOMER (${copies.reduce((n, c) => n + (c.copied?.length || 0), 0)})`}));
    if (!copies.length) {
        wrap.append(el('p', {className: 'muted', textContent: 'Nothing was copied.'}));
        return wrap;
    }
    wrap.append(el('ul', {className: 'history-list'}, ...copies.map(c => el('li', {},
        el('span', {className: 'muted small', textContent: `${dateText(c.at)}${c.user ? ' · ' + c.user : ''}: `}),
        `${c.copied?.length || 0} copied`, c.failed?.length ? el('span', {className: 'history-badge bad', textContent: ` ${c.failed.length} failed`}) : '',
        el('div', {className: 'small', textContent: (c.copied || []).join(', ')}),
        ...(c.failed || []).map(f => el('div', {className: 'small error-text', textContent: `✖ ${f.file}: ${f.error}`})),
    ))));
    return wrap;
}

/* ---------- actions ---------- */

function viewFolderFile(entry, f) {
    showSavedDiff(`${f.path}  (saved ${dateText(f.viewed_at)})`, f.result, folderFileMeta(entry, f), context(entry, f));
}

function viewFileEntry(entry) {
    showSavedDiff(`${entry.title}  (saved ${dateText(entry.created_at)})`, entry.result, fileMeta(entry), context(entry));
}

/** Why "Compare again" is not possible (or '' if it is). */
function compareAgainBlocker(entry) {
    const sides = [entry.sources?.master, entry.sources?.customer];
    if (sides.some(s => !s)) return 'Compare again is not available: a side is missing.';
    if (sides.some(s => s.temporary || (!s.path && s.type !== 'default'))) {
        return 'Compare again is not available: uploaded and downloaded files are not kept. Upload or download them again.';
    }
    return '';
}

async function compareAgain(entry) {
    if (entry.type === 'folders') {
        actions.showMode('folders');
        await actions.compareFolders(entry.sources);
    } else {
        actions.showMode('files');
        await actions.compareFiles(entry.sources.master.path, entry.sources.customer.path);
    }
}

/* ---------- report data ---------- */

function context(entry, file = null) {
    return {
        comparedAt: file?.viewed_at || entry.created_at,
        user: file?.user || entry.user,
        computer: file?.computer || entry.computer,
        note: entry.note,
    };
}

function fileMeta(entry) {
    const side = s => ({name: s?.name || '', location: s?.path || s?.label || '', size: s?.size});
    return {master: side(entry.sources?.master), customer: side(entry.sources?.customer)};
}

function folderFileMeta(entry, f) {
    const row = (entry.result?.files || []).find(r => r.path === f.path) || {};
    const folder = side => entry.sources?.[side]?.path || entry.sources?.[side]?.label || '';
    return {
        master: {name: f.path, location: folder('master'), size: row.source_size, modified: row.source_modified},
        customer: {name: f.path, location: folder('customer'), size: row.destination_size, modified: row.destination_modified},
    };
}

/* ---------- helpers ---------- */

function button(text, onClick, className = '') {
    const b = el('button', {type: 'button', textContent: text, className});
    b.addEventListener('click', event => {
        event.stopPropagation();
        onClick();
    });
    return b;
}

function dateText(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    return isNaN(d) ? iso : d.toLocaleString();
}

function lastPart(path) {
    return String(path || '').split(/[\\/]/).filter(Boolean).pop() || '';
}

/** Full path for local sources, otherwise the label (e.g. "Uploaded ZIP · job.zip"). */
function locationText(s) {
    if (!s) return '—';
    return s.path || s.label || s.name || '—';
}

/** Current user name (kept in this browser). */
export function initUserName() {
    const input = $('userName');
    try {
        state.userName = localStorage.getItem('folderCompare.userName') || '';
    } catch { /* storage blocked */ }
    input.value = state.userName;
    input.addEventListener('change', () => {
        state.userName = input.value.trim().slice(0, 60);
        input.value = state.userName;
        try {
            localStorage.setItem('folderCompare.userName', state.userName);
        } catch { /* storage blocked */ }
    });
}
