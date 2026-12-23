/**
 * Printable change reports.
 *
 * Builds a clean, self-contained report page from a comparison result that is already on
 * screen and opens it in a new window. The user prints it or chooses "Save as PDF" in the
 * print dialog. A small toolbar (not printed) toggles minor changes / identical files.
 *
 *   printFileReport(result, meta, context?)            – one compared file (any format; Excel in detail)
 *   printFolderReport(data, sources?, context?)        – a whole folder comparison
 *
 * context (optional, used when reprinting from History): {comparedAt, user, computer, note}
 *
 * Every value is HTML-escaped: file contents and names are data, never markup.
 */
import {state} from './state.js';
import {formatDate, formatSize} from './utils.js';

const LEVEL = {
    high: {label: 'IMPORTANT', css: 'high'},
    medium: {label: 'REVIEW', css: 'medium'},
    low: {label: 'MINOR', css: 'low'},
};

/* ---------- public ---------- */

/**
 * @param {object} result  result of api/diff.php or api/files.php (type excel|text|archive|image|binary|identical)
 * @param {{mode: string, master: object, customer: object}} meta  what was compared (see sideInfo)
 */
export function printFileReport(result, meta, context = null, live = false) {
    openReport(fileReportHtml(result, meta, context, live));
}

/**
 * @param {object} data     result of api/compare.php
 * @param {object} sources  {master, customer} as described by the server; defaults to the active sources
 */
export function printFolderReport(data, sources = state.sources, context = null) {
    openReport(folderReportHtml(data, sources, context));
}

/** Complete report document (HTML string) for one compared file. */
export function fileReportHtml(result, meta, context = null, live = false) {
    const body = [
        header('File change report', result.file, context),
        comparedTable(meta, 'File'),
        noticeBlock(result),
        fileBody(result, live),
        signOff(),
    ].join('');
    return reportDocument(`Change report – ${result.file}`, body, {
        minor: result.type === 'excel' && result.sheets?.some(s => s.change_levels?.low),
    });
}

/** Complete report document (HTML string) for a folder comparison. */
export function folderReportHtml(data, sources = state.sources, context = null) {
    const s = data.summary;
    const changed = s.different + s.missing + s.extra + (s.offline || 0);
    const body = [
        header('Folder change report', changed ? `${changed} file(s) need review` : 'Folders are in sync', context),
        comparedTable({master: sourceInfo(sources?.master), customer: sourceInfo(sources?.customer)}, 'Folder'),
        summaryBoxes([
            ['Identical', s.same, 'same'], ['Different', s.different, 'high'], ['Missing in CUSTOMER', s.missing, 'medium'],
            ['Extra in CUSTOMER', s.extra, 'info'], ...(s.offline ? [['Online-only', s.offline, 'low']] : []),
        ]),
        folderLists(data.folders),
        folderFiles(data.files),
        signOff(),
    ].join('');
    return reportDocument('Folder change report', body, {identical: s.same > 0});
}

/* ---------- report window ---------- */

function reportDocument(title, body, toggles) {
    const css = new URL('assets/css/report.css', location.href).href;
    const options = [
        toggles.minor ? '<label><input type="checkbox" id="optMinor" checked> Include minor changes</label>' : '',
        toggles.identical ? '<label><input type="checkbox" id="optSame"> Include identical files</label>' : '',
    ].join('');
    return `<!doctype html><html lang="en"><head><meta charset="utf-8">
<title>${esc(title)}</title><link rel="stylesheet" href="${esc(css)}"></head>
<body class="hide-same">
<div class="toolbar no-print">
  <button type="button" id="btnPrint">🖨 Print / Save as PDF</button>
  ${options}
  <span class="hint">Tip: choose "Save as PDF" as the printer to keep a copy with the job.</span>
</div>
<main>${body}</main>
<footer class="print-footer">Folder Compare ${esc(state.version || '')} · generated ${esc(new Date().toLocaleString())}</footer>
</body></html>`;
}

function openReport(html) {
    const win = window.open('', '_blank');
    if (!win) {
        alert('The report window was blocked. Please allow pop-ups for Folder Compare and try again.');
        return;
    }
    win.document.open();
    win.document.write(html);
    win.document.close();

    const doc = win.document;
    doc.getElementById('btnPrint').addEventListener('click', () => win.print());
    doc.getElementById('optMinor')?.addEventListener('change', e => doc.body.classList.toggle('hide-minor', !e.target.checked));
    doc.getElementById('optSame')?.addEventListener('change', e => doc.body.classList.toggle('hide-same', !e.target.checked));
    win.focus();
}

/* ---------- common blocks ---------- */

function header(title, subtitle, context = null) {
    const compared = context?.comparedAt
        ? `<dt>Compared</dt><dd>${esc(new Date(context.comparedAt).toLocaleString())}</dd>` : '';
    const by = context?.user ? `<dt>By</dt><dd>${esc(context.user)}${context.computer ? ` (${esc(context.computer)})` : ''}</dd>` : '';
    const printed = context?.comparedAt ? 'Printed' : 'Date';
    const note = context?.note ? `<p class="report-note"><b>Note:</b> ${esc(context.note)}</p>` : '';
    return `<header class="report-head">
  <div><h1>${esc(title)}</h1><p class="subtitle">${esc(subtitle || '')}</p>${note}</div>
  <dl>${compared}${by}<dt>${printed}</dt><dd>${esc(new Date().toLocaleString())}</dd><dt>Tool</dt><dd>Folder Compare ${esc(state.version || '')}</dd></dl>
</header>`;
}

/** MASTER / CUSTOMER table. side = {name, location, size, modified} (any may be empty). */
function comparedTable(meta, noun) {
    const details = [meta.master, meta.customer].some(s => s.size != null || s.modified); // folders have neither
    const row = (label, s) => `<tr><th>${esc(label)}</th><td><strong>${esc(s.name || '')}</strong>${s.location
        ? `<br><span class="muted">${esc(s.location)}</span>` : ''}</td>${details ? `<td>${s.size != null ? esc(formatSize(s.size)) : ''}</td>
<td>${s.modified ? esc(formatDate(s.modified)) : ''}</td>` : ''}</tr>`;
    return `<section><h2>Compared</h2><table class="grid compact">
<thead><tr><th></th><th>${esc(noun)}</th>${details ? '<th>Size</th><th>Last modified</th>' : ''}</tr></thead><tbody>
${row('MASTER (reference)', meta.master)}${row('CUSTOMER (to review)', meta.customer)}
</tbody></table></section>`;
}

function summaryBoxes(boxes) {
    return `<section class="boxes">${boxes.map(([label, n, css]) =>
        `<div class="box ${css}"><strong>${esc(n)}</strong><span>${esc(label)}</span></div>`).join('')}</section>`;
}

function noticeBlock(result) {
    const notes = [];
    if (result.notice) notes.push(result.notice);
    if (result.legacy_format) notes.push('One workbook is in the old Excel 2.x–4.0 format: formulas are compared by their saved results.');
    return notes.length ? `<p class="notice">${notes.map(esc).join(' ')}</p>` : '';
}

function signOff() {
    return `<section class="signoff avoid-break"><h2>Review sign-off</h2>
<table class="grid"><tbody>
<tr><th>Reviewed by</th><td></td><th>Date</th><td></td></tr>
<tr><th>Approved by</th><td></td><th>Date</th><td></td></tr>
<tr><th>Comments</th><td colspan="3" class="tall"></td></tr>
</tbody></table></section>`;
}

/* ---------- file report bodies ---------- */

function fileBody(result, live) {
    switch (result.type) {
        case 'excel': return excelBody(result);
        case 'text': return textBody(result);
        case 'archive': return archiveBody(result);
        case 'image': return imageBody(result, live);
        case 'identical': return `<section><p class="ok">✔ The two files are byte-for-byte identical. Nothing to review.</p></section>`;
        default: return binaryBody(result);
    }
}

function excelBody(result) {
    const sheets = result.sheets || [];
    const notes = (result.sheet_changes || []).map(c => `<li>${esc(c.sheet)} — ${esc(c.status)}</li>`).join('');
    return (notes ? `<section><h2>Worksheets</h2><ul>${notes}</ul></section>` : '') + sheets.map(excelSheet).join('');
}

function excelSheet(sheet) {
    const c = sheet.counts;
    const lv = sheet.change_levels || {high: 0, medium: 0, low: 0};
    const titles = Object.fromEntries(sheet.columns.map(col => [col.col, col.title]));
    const keyTitle = titles[sheet.key_column] || 'Row';
    const rows = sheet.rows.filter(r => r.status !== 'same');

    const important = rows.filter(r => r.level === 'high');
    const review = rows.filter(r => r.level === 'medium');
    const minor = rows.filter(r => r.level === 'low');

    const layout = sheet.layout?.matched_by === 'header' && (sheet.layout.moved.length || sheet.layout.only_in_customer.length || sheet.layout.only_in_master.length)
        ? `<p class="notice">The two files have a different column layout; columns were matched by their header names.${
            sheet.layout.only_in_customer.length ? ' Only in CUSTOMER: ' + esc(sheet.layout.only_in_customer.join(', ')) + '.' : ''}${
            sheet.layout.only_in_master.length ? ' Only in MASTER: ' + esc(sheet.layout.only_in_master.join(', ')) + '.' : ''}</p>` : '';

    if (!rows.length) {
        return `<section><h2>Sheet: ${esc(sheet.name)}</h2>${layout}<p class="ok">✔ No differences in this sheet.</p></section>`;
    }

    const table = (title, list, css, extraClass = '') => list.length ? `<section class="${extraClass}">
<h3 class="level-title ${css}">${esc(title)} (${list.length})</h3>
<table class="grid changes"><thead><tr><th class="w-row">Row</th><th class="w-change">Change</th><th class="w-key">${esc(keyTitle)}</th><th>Details</th></tr></thead>
<tbody>${list.map(r => excelRow(r, titles, sheet.key_column)).join('')}</tbody></table></section>` : '';

    return `<section><h2>Sheet: ${esc(sheet.name)}</h2>
${summaryBoxes([
        ['Important', important.length, 'high'], ['To review', review.length, 'medium'], ['Minor', minor.length, 'low'],
        ['New rows', c.added, 'info'], ['Removed rows', c.removed, 'info'], ['Unchanged rows', c.same, 'same'],
    ])}
<p>Compared with MASTER, CUSTOMER has <b>${c.added}</b> new, <b>${c.removed}</b> removed and <b>${c.changed}</b> changed rows;
${c.same} rows are unchanged. New and removed rows always count as important, so <b>${important.length}</b> rows are important
(${lv.high} changed + ${c.added} new + ${c.removed} removed), <b>${review.length}</b> need a review and <b>${minor.length}</b> have only minor changes.</p>${layout}</section>
${table('Important changes', important, 'high')}
${table('Changes to review', review, 'medium')}
${table('Minor changes', minor, 'low', 'minor-section')}`;
}

function excelRow(row, titles, keyColumn) {
    const label = row.master_row && row.customer_row && row.master_row !== row.customer_row
        ? `${row.master_row} → ${row.customer_row}` : String(row.customer_row ?? row.master_row);
    const change = {added: 'New row', removed: 'Removed row', changed: 'Changed'}[row.status];
    const key = row.values?.[keyColumn] ?? '';
    const level = LEVEL[row.level] || LEVEL.medium;

    let details;
    if (row.status === 'changed') {
        const items = row.items || [];
        const main = items.filter(i => i.level !== 'low');
        const minor = items.filter(i => i.level === 'low');
        details = `<ul class="items">${(main.length ? main : minor).map(itemHtml).join('')}</ul>${
            main.length && minor.length ? `<ul class="items minor-items">${minor.map(itemHtml).join('')}</ul>` : ''}`;
    } else {
        const fields = Object.entries(row.values || {}).filter(([col]) => col !== keyColumn);
        details = fields.map(([col, v]) => `<b>${esc(titles[col] || col)}:</b> ${esc(v)}`).join('; ');
    }
    return `<tr class="${row.status} lvl-${level.css}"><td>${esc(label)}</td>
<td><span class="tag ${level.css}">${esc(level.label)}</span><br>${esc(change)}</td>
<td><strong>${esc(key)}</strong></td><td>${details}</td></tr>`;
}

const src = s => esc([s.mfg, s.pn].filter(Boolean).filter((v, i, a) => a.indexOf(v) === i).join(' '));
const change = (a, b) => `<del>${esc(a)}</del> → <ins>${esc(b)}</ins>`;

function itemHtml(i) {
    const lvl = `<span class="lvl ${LEVEL[i.level].css}">${LEVEL[i.level].label}</span> `;
    switch (i.kind) {
        case 'field':
            return `<li class="${i.level}">${lvl}<b>${esc(i.title)}:</b> ${i.old === '' ? `<ins>${esc(i.new)}</ins> (added)`
                : i.new === '' ? `<del>${esc(i.old)}</del> (cleared)` : change(i.old, i.new)}${i.note ? ` <i>(${esc(i.note)})</i>` : ''}</li>`;
        case 'primary_replaced':
            return `<li class="${i.level}">${lvl}<b>Main part replaced:</b> <del>${src(i.old)}</del> → <ins>${src(i.new)}</ins></li>`;
        case 'source_removed':
            return `<li class="${i.level}">${lvl}<b>${i.primary ? 'Main part removed' : 'Approved alternate removed'}:</b> <del>${src(i)}</del></li>`;
        case 'source_added':
            return `<li class="${i.level}">${lvl}<b>${i.primary ? 'New main part' : 'New approved alternate'}:</b> <ins>${src(i)}</ins></li>`;
        case 'primary_changed':
            return `<li class="${i.level}">${lvl}<b>Main part is now</b> ${src(i)} <i>(was already an approved alternate)</i></li>`;
        case 'reordered':
            return `<li class="${i.level}">${lvl}<b>Approved parts reordered</b> <i>(same parts, different Manufacturer / Alt columns)</i></li>`;
        case 'pn_variant':
            return `<li class="${i.level}">${lvl}<b>Packaging / ordering code${i.mfg ? ' (' + esc(i.mfg) + ')' : ''}:</b> ${change(i.old, i.new)} <i>(same part)</i></li>`;
        case 'mfg_renamed':
            return `<li class="${i.level}">${lvl}<b>Manufacturer name for ${esc(i.pn)}:</b> ${change(i.old, i.new)} <i>(same part number)</i></li>`;
        default:
            return `<li>${esc(JSON.stringify(i))}</li>`;
    }
}

function textBody(result) {
    if (!result.diff) {
        return `<section><p class="ok">✔ No text differences${result.line_endings_differ ? ' (only line endings differ)' : ''}.</p></section>`;
    }
    const lines = result.diff.replace(/\n$/, '').split('\n');
    const added = lines.filter(l => /^\+(?!\+\+)/.test(l)).length;
    const removed = lines.filter(l => /^-(?!--)/.test(l)).length;
    const html = lines.map(l => {
        const cls = l.startsWith('+++') || l.startsWith('---') ? 'file' : l.startsWith('+') ? 'add' : l.startsWith('-') ? 'del'
            : l.startsWith('@@') ? 'hunk' : 'ctx';
        return `<div class="ln ${cls}">${esc(l) || '&nbsp;'}</div>`;
    }).join('');
    return `<section>${summaryBoxes([['Lines added', added, 'info'], ['Lines removed', removed, 'high']])}
<h2>Changed lines</h2><p class="muted">Lines starting with <b>+</b> are only in CUSTOMER, <b>−</b> only in MASTER; other lines are unchanged context.${
        result.encoding && result.encoding !== 'UTF-8' ? ' Encoding: ' + esc(result.encoding) + '.' : ''}</p>
<div class="code">${html}</div></section>`;
}

function archiveBody(result) {
    const c = result.counts;
    const rows = result.entries.map(e => `<tr><td>${esc(e.name)}</td><td>${esc({changed: 'Changed', added: 'Only in CUSTOMER', removed: 'Only in MASTER'}[e.status])}</td>
<td>${esc(formatSize(e.master_size))}</td><td>${esc(formatSize(e.customer_size))}</td></tr>`).join('');
    return `<section>${summaryBoxes([['Changed', c.changed, 'high'], ['Added', c.added, 'info'], ['Removed', c.removed, 'medium'], ['Identical', c.same, 'same']])}
${rows ? `<h2>Files inside the archive</h2><table class="grid"><thead><tr><th>File</th><th>Status</th><th>MASTER size</th><th>CUSTOMER size</th></tr></thead><tbody>${rows}</tbody></table>`
        : '<p class="ok">Every file inside the archive is identical.</p>'}</section>`;
}

/** live: the diff viewer is showing this result, so its pictures can be copied. Saved (History) entries have no pictures. */
function imageBody(result, live) {
    const dims = i => `${i.width} × ${i.height}px, ${formatSize(i.size)}`;
    if (!live) {
        return `<section><p>MASTER ${esc(dims(result.master))} · CUSTOMER ${esc(dims(result.customer))}</p></section>`;
    }
    const canvas = document.querySelector('.image-diff-canvas');
    const diff = canvas && canvas.width ? canvas.toDataURL('image/png') : '';
    const img = (label, side) => {
        const url = document.querySelector(`.image-figure img[alt^="${label}"]`)?.src || '';
        return `<figure><figcaption>${esc(label)}</figcaption>${url ? `<img src="${esc(url)}" alt="">` : ''}</figure>`;
    };
    return `<section><p>MASTER ${esc(dims(result.master))} · CUSTOMER ${esc(dims(result.customer))}</p>
<div class="images">${img('MASTER', 'master')}${img('CUSTOMER', 'customer')}${diff ? `<figure><figcaption>Differences (red)</figcaption><img src="${diff}" alt=""></figure>` : ''}</div></section>`;
}

function binaryBody(result) {
    const strings = result.strings_diff
        ? `<h2>Readable text inside the files</h2><div class="code">${result.strings_diff.replace(/\n$/, '').split('\n').map(l =>
            `<div class="ln ${l.startsWith('+') && !l.startsWith('+++') ? 'add' : l.startsWith('-') && !l.startsWith('---') ? 'del' : 'ctx'}">${esc(l) || '&nbsp;'}</div>`).join('')}</div>`
        : '';
    return `<section><p>MASTER ${esc(formatSize(result.source_size))} · CUSTOMER ${esc(formatSize(result.destination_size))} ·
${esc(result.hex?.differing_rows ?? 0)} differing 16-byte blocks</p>${strings}
<p class="muted small">MASTER SHA-256: ${esc(result.source_hash || '')}<br>CUSTOMER SHA-256: ${esc(result.destination_hash || '')}</p></section>`;
}

/* ---------- folder report ---------- */

function sourceInfo(source) {
    const s = source || {};
    const location = s.path || s.label || '';
    return {name: location.split(/[\\/]/).filter(Boolean).pop() || s.label || '', location};
}

function folderLists(folders) {
    if (!folders.missing.length && !folders.extra.length) return '';
    const list = (title, items) => items.length ? `<p><b>${esc(title)}:</b> ${items.map(esc).join(', ')}</p>` : '';
    return `<section><h2>Folders</h2>${list('Only in MASTER (missing in CUSTOMER)', folders.missing)}${list('Only in CUSTOMER (extra)', folders.extra)}</section>`;
}

function folderFiles(files) {
    const groups = [
        ['different', 'Different files', 'high'], ['missing', 'Missing in CUSTOMER', 'medium'],
        ['extra', 'Extra in CUSTOMER', 'info'], ['offline', 'Online-only (not downloaded, not compared)', 'low'],
        ['same', 'Identical files', 'same'],
    ];
    return groups.map(([status, title, css]) => {
        const list = files.filter(f => f.status === status);
        if (!list.length) return '';
        const rows = list.map(f => `<tr><td>${esc(f.path)}</td><td>${esc(formatSize(f.source_size))}</td>
<td>${f.source_modified ? esc(formatDate(f.source_modified)) : ''}</td><td>${esc(formatSize(f.destination_size))}</td>
<td>${f.destination_modified ? esc(formatDate(f.destination_modified)) : ''}</td></tr>`).join('');
        return `<section class="${status === 'same' ? 'same-section' : ''}"><h3 class="level-title ${css}">${esc(title)} (${list.length})</h3>
<table class="grid"><thead><tr><th>File</th><th>MASTER size</th><th>MASTER modified</th><th>CUSTOMER size</th><th>CUSTOMER modified</th></tr></thead>
<tbody>${rows}</tbody></table></section>`;
    }).join('');
}

/* ---------- helpers ---------- */

function esc(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
}
