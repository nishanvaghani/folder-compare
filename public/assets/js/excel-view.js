/**
 * Readable Excel comparison for non-technical users.
 *
 * Shows each worksheet like a spreadsheet: one line per row with real column
 * titles. New rows are green, removed rows red, and changed cells show
 * "old → new". A plain-English summary sits on top; the technical
 * cell-by-cell list is still available under "Advanced".
 */
import {$, el} from './utils.js';

const PAGE_SIZE = 300;

const STATUS = {
    added: {label: 'New', css: 'row-added', word: 'new'},
    removed: {label: 'Removed', css: 'row-removed', word: 'removed'},
    changed: {label: 'Changed', css: 'row-changed', word: 'changed'},
    same: {label: 'Unchanged', css: 'row-same', word: 'unchanged'},
};

export function renderExcel(result, content) {
    const sheets = result.sheets || [];
    const totals = {added: 0, removed: 0, changed: 0, same: 0};
    sheets.forEach(sheet => Object.keys(totals).forEach(key => totals[key] += sheet.counts[key]));

    $('diffSummary').textContent =
        `${plural(totals.added, 'new row')} · ${plural(totals.removed, 'removed row')} · ` +
        `${plural(totals.changed, 'changed row')} · ${plural(totals.same, 'unchanged row')}`;

    if (result.sheet_changes?.length) {
        content.append(el('div', {className: 'xl-sheet-notes'},
            ...result.sheet_changes.map(item => el('p', {textContent: sheetNote(item)}))));
    }

    const body = el('div', {className: 'xl-body'});
    if (sheets.length > 1) {
        const tabs = el('div', {className: 'xl-tabs', role: 'tablist'});
        sheets.forEach((sheet, index) => {
            const changes = sheet.counts.added + sheet.counts.removed + sheet.counts.changed;
            const tab = el('button', {type: 'button', className: 'xl-tab'},
                sheet.name, el('span', {className: 'xl-tab-count' + (changes ? ' has-changes' : ''), textContent: changes}));
            tab.addEventListener('click', () => {
                tabs.querySelectorAll('.xl-tab').forEach(other => other.classList.toggle('active', other === tab));
                body.replaceChildren(sheetPanel(sheet));
            });
            tabs.append(tab);
        });
        content.append(tabs);
        const first = Math.max(0, sheets.findIndex(s => s.counts.added + s.counts.removed + s.counts.changed > 0));
        tabs.children[first].classList.add('active');
        body.append(sheetPanel(sheets[first]));
    } else if (sheets.length === 1) {
        body.append(sheetPanel(sheets[0]));
    }
    content.append(body, advancedCellList(result));
}

/* ---------- one worksheet ---------- */

function sheetPanel(sheet) {
    const {counts} = sheet;
    const panel = el('div', {className: 'xl-sheet'});
    panel.append(headline(sheet));
    const layoutNote = layoutNotice(sheet.layout);
    if (layoutNote) panel.append(layoutNote);

    const topColumns = Object.entries(sheet.column_changes || {}).slice(0, 5);
    if (topColumns.length) {
        panel.append(el('p', {className: 'xl-columns-hint'},
            'Most changes are in: ',
            ...topColumns.flatMap(([title, n], i) => [i ? ', ' : '', el('strong', {textContent: title}), ` (${n})`])));
    }

    const changeCount = counts.added + counts.removed + counts.changed;
    if (!changeCount) {
        return panel;
    }

    // Filters. "Needs review" (default) hides rows whose only changes are minor.
    const levels = sheet.change_levels || {high: counts.changed, medium: 0, low: 0};
    const reviewCount = counts.added + counts.removed + levels.high + levels.medium;
    const view = {status: levels.low ? 'review' : 'all', showUnchanged: false, allColumns: false, limit: PAGE_SIZE};
    const filters = el('div', {className: 'xl-filters'});
    const chip = (status, text, count, title = '') => {
        const button = el('button', {type: 'button', className: `chip xl-chip-${status}`, textContent: `${text} (${count})`, title});
        button.dataset.status = status;
        button.addEventListener('click', () => { view.status = status; view.limit = PAGE_SIZE; draw(); });
        return button;
    };
    if (levels.low) {
        filters.append(chip('review', 'Needs review', reviewCount, 'New, removed and changed rows, without rows whose only changes are minor'));
    }
    filters.append(chip('all', 'All changes', changeCount));
    if (counts.added) filters.append(chip('added', 'New rows', counts.added));
    if (counts.removed) filters.append(chip('removed', 'Removed rows', counts.removed));
    if (counts.changed) filters.append(chip('changed', 'Changed rows', counts.changed));
    if (levels.low) {
        filters.append(chip('minor', 'Minor only', levels.low, 'Rows with only minor changes: reordered approved sources, packaging codes, manufacturer names, library names, cost'));
    }
    const unchangedBox = el('input', {type: 'checkbox'});
    unchangedBox.addEventListener('change', () => { view.showUnchanged = unchangedBox.checked; draw(); });
    if (!sheet.unchanged_omitted && counts.same) {
        filters.append(el('label', {className: 'xl-toggle'}, unchangedBox, ` Show unchanged rows (${counts.same})`));
    }
    const columnsBox = el('input', {type: 'checkbox'});
    columnsBox.addEventListener('change', () => { view.allColumns = columnsBox.checked; draw(); });
    filters.append(el('label', {className: 'xl-toggle'}, columnsBox, ` Show all spreadsheet columns (${sheet.columns.length})`));
    panel.append(filters, legend());

    const tableHolder = el('div');
    panel.append(tableHolder);

    function draw() {
        filters.querySelectorAll('.chip').forEach(c => c.classList.toggle('active', c.dataset.status === view.status));
        const rows = sheet.rows.filter(row => {
            if (row.status === 'same') return view.showUnchanged && view.status === 'all';
            if (view.status === 'all') return true;
            if (view.status === 'review') return row.level !== 'low';
            if (view.status === 'minor') return row.level === 'low';
            return row.status === view.status;
        });
        tableHolder.replaceChildren(rowTable(sheet, rows.slice(0, view.limit), view.allColumns));
        if (rows.length > view.limit) {
            const more = el('button', {type: 'button', className: 'btn-secondary xl-more',
                textContent: `Show ${Math.min(PAGE_SIZE, rows.length - view.limit)} more of ${rows.length - view.limit} remaining rows`});
            more.addEventListener('click', () => { view.limit += PAGE_SIZE; draw(); });
            tableHolder.append(more);
        }
    }
    draw();
    return panel;
}

function headline(sheet) {
    const {counts} = sheet;
    if (sheet.only_in === 'customer') {
        return el('p', {className: 'xl-headline', textContent: `This sheet exists only in CUSTOMER (${plural(counts.added, 'row')}).`});
    }
    if (sheet.only_in === 'master') {
        return el('p', {className: 'xl-headline', textContent: `This sheet was removed in CUSTOMER (it had ${plural(counts.removed, 'row')}).`});
    }
    const parts = [];
    if (counts.added) parts.push(el('strong', {className: 'txt-added', textContent: plural(counts.added, 'new row')}));
    if (counts.removed) parts.push(el('strong', {className: 'txt-removed', textContent: plural(counts.removed, 'removed row')}));
    if (counts.changed) parts.push(el('strong', {className: 'txt-changed', textContent: plural(counts.changed, 'changed row')}));
    if (!parts.length) {
        return el('p', {className: 'xl-headline', textContent: '✔ No differences in this sheet.'});
    }
    const joined = parts.flatMap((part, i) => [i === 0 ? '' : i === parts.length - 1 ? ' and ' : ', ', part]);
    const line = el('p', {className: 'xl-headline'}, 'Compared with MASTER, CUSTOMER has ', ...joined,
        `. ${plural(counts.same, 'row')} ${counts.same === 1 ? 'is' : 'are'} unchanged.`);

    const levels = sheet.change_levels;
    if (!levels || !counts.changed) return line;
    const levelParts = [];
    if (levels.high) levelParts.push(el('strong', {className: 'txt-removed', textContent: `${levels.high} important`}));
    if (levels.medium) levelParts.push(el('strong', {className: 'txt-changed', textContent: `${levels.medium} to review`}));
    if (levels.low) levelParts.push(el('strong', {className: 'txt-minor', textContent: `${levels.low} minor`}));
    const joinedLevels = levelParts.flatMap((part, i) => [i === 0 ? '' : i === levelParts.length - 1 ? ' and ' : ', ', part]);
    return el('div', {}, line, el('p', {className: 'xl-levels'}, `Of the ${plural(counts.changed, 'changed row')}: `, ...joinedLevels,
        levels.low ? ' (minor = same approved parts reordered, packaging codes, manufacturer names, library names, cost).' : '.'));
}

/** Explains when the two files have a different column layout. */
function layoutNotice(layout) {
    if (!layout || layout.matched_by !== 'header') return null;
    const {only_in_master: removed, only_in_customer: added, moved} = layout;
    if (!removed.length && !added.length && !moved.length) return null;

    const list = names => names.slice(0, 8).join(', ') + (names.length > 8 ? ` … (+${names.length - 8} more)` : '');
    const items = [];
    if (added.length) items.push(el('li', {}, el('strong', {textContent: 'Columns only in CUSTOMER: '}), list(added)));
    if (removed.length) items.push(el('li', {}, el('strong', {textContent: 'Columns only in MASTER: '}), list(removed)));
    if (moved.length) {
        const example = moved[0];
        items.push(el('li', {}, el('strong', {textContent: `${moved.length} column(s) are in a different position`}),
            ` — for example “${example.title}” is column ${example.master_col} in MASTER and ${example.customer_col} in CUSTOMER.`));
    }
    return el('div', {className: 'xl-layout-note'},
        el('p', {textContent: 'ℹ The two files have a different column layout, so columns were matched by their header names (not by column letter).'}),
        el('ul', {}, ...items));
}

function legend() {
    return el('div', {className: 'xl-legend'},
        el('span', {className: 'xl-legend-item row-added', textContent: 'New row (only in CUSTOMER)'}),
        el('span', {className: 'xl-legend-item row-removed', textContent: 'Removed row (only in MASTER)'}),
        el('span', {className: 'xl-legend-item row-changed'},
            'Changed: ', el('del', {textContent: 'old value'}), ' → ', el('ins', {textContent: 'new value'})),
        el('span', {className: 'xl-badge level-high', textContent: 'Important'}),
        el('span', {className: 'xl-badge level-medium', textContent: 'Review'}),
        el('span', {className: 'xl-badge level-low', textContent: 'Minor'}));
}

/* ---------- table ---------- */

/**
 * Row | Change | <identifying column> | What changed (plain words) | [all spreadsheet columns]
 */
function rowTable(sheet, rows, allColumns) {
    const titles = Object.fromEntries(sheet.columns.map(c => [c.col, c.title]));
    const key = sheet.columns.find(c => c.col === sheet.key_column);
    const extra = allColumns ? sheet.columns.filter(c => c !== key) : [];

    const header = c => el('th', {title: columnTooltip(c)}, c.title, el('span', {className: 'xl-col-letter', textContent: columnLetters(c)}));
    const head = el('tr', {},
        el('th', {className: 'xl-rownum', textContent: 'Row'}),
        el('th', {textContent: 'Change'}),
        ...(key ? [header(key)] : []),
        el('th', {className: 'xl-what', textContent: 'What changed'}),
        ...extra.map(header));

    const body = rows.map(row => {
        const status = STATUS[row.status];
        const badges = [el('span', {className: `xl-badge ${status.css}`, textContent: status.label})];
        if (row.status === 'changed' && row.level) {
            badges.push(el('span', {className: `xl-badge level-${row.level}`, textContent: LEVEL_LABEL[row.level]}));
        }
        return el('tr', {className: `${status.css} level-row-${row.level || 'none'}`},
            el('td', {className: 'xl-rownum', textContent: rowLabel(row), title: rowTitle(row)}),
            el('td', {className: 'xl-badges'}, ...badges),
            ...(key ? [valueCell(row, key.col)] : []),
            whatChangedCell(row, titles, sheet.key_column),
            ...extra.map(c => valueCell(row, c.col)));
    });

    return el('div', {className: 'xl-table-wrap'},
        el('table', {className: 'xl-table'}, el('thead', {}, head), el('tbody', {}, ...body)));
}

/** "H", "H → I" (moved), "only CUSTOMER: I" */
function columnLetters(c) {
    if (c.master_col && c.customer_col) return c.master_col === c.customer_col ? c.master_col : `${c.master_col} → ${c.customer_col}`;
    return c.customer_col ? `only CUSTOMER: ${c.customer_col}` : `only MASTER: ${c.master_col}`;
}

function columnTooltip(c) {
    return [c.master_col && `Column ${c.master_col} in MASTER`, c.customer_col && `column ${c.customer_col} in CUSTOMER`]
        .filter(Boolean).join(', ');
}

const LEVEL_LABEL = {high: 'Important', medium: 'Review', low: 'Minor'};

/** "Renesas 553MILFT" */
function source(s) {
    return [s.mfg, s.pn].filter(Boolean).filter((v, i, a) => a.indexOf(v) === i).join(' ');
}

/** One change of a row, as a list item (see ChangeClassifier for the kinds). */
function changeItem(item) {
    const li = el('li', {className: `xl-item level-${item.level}`});
    const from = (a, b) => [el('del', {textContent: a}), el('span', {className: 'xl-arrow', textContent: ' → '}), el('ins', {textContent: b})];
    switch (item.kind) {
        case 'field':
            li.append(el('strong', {textContent: item.title + ': '}));
            if (item.old === '') li.append(el('ins', {textContent: item.new}), el('span', {className: 'xl-note', textContent: ' (added)'}));
            else if (item.new === '') li.append(el('del', {textContent: item.old}), el('span', {className: 'xl-note', textContent: ' (cleared)'}));
            else li.append(...from(item.old, item.new));
            if (item.note) li.append(el('span', {className: 'xl-note', textContent: ` (${item.note})`}));
            break;
        case 'primary_replaced':
            li.append(el('strong', {textContent: 'Main part replaced: '}), ...from(source(item.old), source(item.new)));
            break;
        case 'source_removed':
            li.append(el('strong', {textContent: item.primary ? 'Main part removed: ' : 'Approved alternate removed: '}),
                el('del', {textContent: source(item)}));
            break;
        case 'source_added':
            li.append(el('strong', {textContent: item.primary ? 'New main part: ' : 'New approved alternate: '}),
                el('ins', {textContent: source(item)}));
            break;
        case 'primary_changed':
            li.append(el('strong', {textContent: 'Main part is now '}), source(item),
                el('span', {className: 'xl-note', textContent: ' (it was already an approved alternate)'}));
            break;
        case 'reordered':
            li.append(el('strong', {textContent: 'Approved parts reordered'}),
                el('span', {className: 'xl-note', textContent: ' (same parts, different Manufacturer / Alt columns)'}));
            break;
        case 'pn_variant':
            li.append(el('strong', {textContent: `Packaging / ordering code${item.mfg ? ' (' + item.mfg + ')' : ''}: `}),
                ...from(item.old, item.new), el('span', {className: 'xl-note', textContent: ' (same part)'}));
            break;
        case 'mfg_renamed':
            li.append(el('strong', {textContent: `Manufacturer name for ${item.pn}: `}), ...from(item.old, item.new),
                el('span', {className: 'xl-note', textContent: ' (same part number)'}));
            break;
        default:
            li.textContent = JSON.stringify(item);
    }
    return li;
}

/** Plain-language description of a row: rated changes, or the contents of a new/removed row. */
function whatChangedCell(row, titles, keyColumn) {
    const list = el('ul', {className: 'xl-what-list'});

    if (row.status === 'changed' && row.items) {
        const main = row.items.filter(i => i.level !== 'low');
        const minor = row.items.filter(i => i.level === 'low');
        if (!main.length) {
            // Only minor changes: show them, greyed.
            minor.forEach(i => list.append(changeItem(i)));
            return el('td', {className: 'xl-what'}, list);
        }
        main.forEach(i => list.append(changeItem(i)));
        const cell = el('td', {className: 'xl-what'}, list);
        if (minor.length) {
            cell.append(el('details', {className: 'xl-minor'},
                el('summary', {textContent: `+ ${minor.length} minor change${minor.length === 1 ? '' : 's'}`}),
                el('ul', {className: 'xl-what-list'}, ...minor.map(changeItem))));
        }
        return cell;
    }

    if (row.status === 'changed') {
        for (const [col, old] of Object.entries(row.old || {})) {
            const now = row.values?.[col] ?? '';
            const item = el('li', {}, el('strong', {textContent: (titles[col] || col) + ': '}));
            if (old === '') item.append(el('ins', {textContent: now}), el('span', {className: 'xl-note', textContent: ' (added)'}));
            else if (now === '') item.append(el('del', {textContent: old}), el('span', {className: 'xl-note', textContent: ' (cleared)'}));
            else item.append(el('del', {textContent: old}), el('span', {className: 'xl-arrow', textContent: ' → '}), el('ins', {textContent: now}));
            list.append(item);
        }
    } else {
        const prefix = {added: 'New row with ', removed: 'Removed row with ', same: ''}[row.status];
        const fields = Object.entries(row.values || {}).filter(([col]) => col !== keyColumn);
        const shown = fields.slice(0, 6);
        const item = el('li', {}, prefix);
        shown.forEach(([col, value], i) => item.append(i ? '; ' : '', el('strong', {textContent: (titles[col] || col) + ': '}), value));
        if (fields.length > shown.length) item.append(` … (+${fields.length - shown.length} more)`);
        list.append(item);
    }
    return el('td', {className: 'xl-what'}, list);
}

function valueCell(row, col) {
    const value = row.values?.[col] ?? '';
    if (row.status === 'changed' && row.old && col in row.old) {
        const old = row.old[col];
        const cell = el('td', {className: 'xl-cell-changed'});
        if (old !== '') cell.append(el('del', {textContent: old}));
        if (old !== '' && value !== '') cell.append(el('span', {className: 'xl-arrow', textContent: ' → '}));
        if (value !== '') cell.append(el('ins', {textContent: value}));
        if (old === '') cell.append(el('span', {className: 'xl-note', textContent: ' (was empty)'}));
        if (value === '') cell.append(el('span', {className: 'xl-note', textContent: ' (now empty)'}));
        return cell;
    }
    return el('td', {textContent: value});
}

function rowLabel(row) {
    if (row.master_row && row.customer_row && row.master_row !== row.customer_row) {
        return `${row.master_row} → ${row.customer_row}`;
    }
    return String(row.customer_row ?? row.master_row);
}

function rowTitle(row) {
    const parts = [];
    if (row.master_row) parts.push(`row ${row.master_row} in MASTER`);
    if (row.customer_row) parts.push(`row ${row.customer_row} in CUSTOMER`);
    return parts.join(', ');
}

/* ---------- advanced: individual cells ---------- */

const CELL_ROW_CLASS = {'Changed': 'excel-changed', 'Added in CUSTOMER': 'excel-added', 'Removed from CUSTOMER': 'excel-removed'};

function advancedCellList(result) {
    const details = el('details', {className: 'xl-advanced'},
        el('summary', {textContent: `Advanced: list of individual cell differences by cell address (${result.total_changes})`}));
    details.addEventListener('toggle', () => {
        if (!details.open || details.dataset.rendered) return;
        details.dataset.rendered = '1';
        const show = (value, kind) => value === '' ? '(blank)' : value + (kind === 'Formula' ? ' ƒ' : '');
        const rows = (result.changes || []).map(change => el('tr', {className: CELL_ROW_CLASS[change.status] || ''},
            el('td', {textContent: change.sheet}),
            el('td', {className: 'excel-cell-ref', textContent: change.cell}),
            el('td', {textContent: change.status}),
            el('td', {className: 'excel-value', textContent: show(change.master, change.master_kind)}),
            el('td', {className: 'excel-value', textContent: show(change.customer, change.customer_kind)})));
        const head = el('tr', {}, ...['Worksheet', 'Cell', 'Status', 'MASTER value', 'CUSTOMER value'].map(t => el('th', {textContent: t})));
        details.append(
            el('p', {className: 'diff-note', textContent: 'Compares the same cell address in both files. ' +
                'Inserted or deleted rows make many cells below them appear changed — the row view above avoids this.'}),
            el('div', {className: 'excel-table-wrap'}, el('table', {className: 'excel-diff-table'}, el('thead', {}, head), el('tbody', {}, ...rows))));
        if (result.truncated) {
            details.append(el('p', {className: 'excel-limit-note', textContent: `Showing the first ${result.limit} of ${result.total_changes}.`}));
        }
    });
    return details;
}

/* ---------- text helpers ---------- */

function plural(count, noun) {
    return `${count.toLocaleString()} ${noun}${count === 1 ? '' : 's'}`;
}

function sheetNote(item) {
    if (item.status.startsWith('Renamed')) return `Worksheet renamed: ${item.sheet} (compared as the same sheet).`;
    if (item.status === 'Added in CUSTOMER') return `New worksheet in CUSTOMER: “${item.sheet}”.`;
    if (item.status === 'Removed from CUSTOMER') return `Worksheet “${item.sheet}” is missing in CUSTOMER.`;
    return `${item.sheet}: ${item.status}`;
}
