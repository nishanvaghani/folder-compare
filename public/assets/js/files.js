/**
 * "Compare two files": choose File A and File B (path, URL or upload) and show their differences.
 */
import {apiRequest} from './api.js';
import {showError, showFileDiff, showLoading} from './diff-viewer.js';
import {state} from './state.js';
import {initCardTabs, setCardProgress, uploadItems} from './upload.js';
import {$, formatSize} from './utils.js';

const TYPE_NAMES = {path: 'Local file', upload: 'Uploaded', url: 'From URL'};

export function initFileComparison() {
    document.querySelectorAll('.file-card').forEach(initCard);
    $('compareFilesBtn').addEventListener('click', compareFiles);
    $('swapFilesBtn').addEventListener('click', () =>
        runAction(null, 'Swapping…', {action: 'swap'}, 'File A and File B swapped.'));
    renderFiles(state.files);
}

function card(side) {
    return document.querySelector(`.file-card[data-side="${side}"]`);
}

/** History "Compare again": select both saved file paths, then compare. */
export async function compareSavedFiles(masterPath, customerPath) {
    await runAction('master', 'Opening file…', {action: 'input', side: 'master', value: masterPath}, 'File A selected.');
    await runAction('customer', 'Opening file…', {action: 'input', side: 'customer', value: customerPath}, 'File B selected.');
    if (state.files.master?.path === masterPath && state.files.customer?.path === customerPath) await compareFiles();
}

function message(text, type = 'success') {
    const element = $('filesMessage');
    element.textContent = text;
    element.className = 'message ' + type;
}

function initCard(cardElement) {
    const side = cardElement.dataset.side;
    const label = side === 'master' ? 'File A' : 'File B';
    initCardTabs(cardElement);

    cardElement.querySelector('.file-url-form').addEventListener('submit', event => {
        event.preventDefault();
        const value = cardElement.querySelector('.input-url').value.trim();
        const isWeb = /^["']?(https?:\/\/|www\.)/i.test(value);
        runAction(side, isWeb ? 'Downloading…' : 'Opening file…', {action: 'input', side, value}, `${label} selected.`);
    });

    const input = cardElement.querySelector('.input-file');
    input.addEventListener('change', async () => {
        const file = input.files?.[0];
        input.value = '';
        if (!file) return;
        await runTask(side, 'Starting upload…', async () => {
            const result = await uploadItems({
                side, items: [{file, path: file.name}], target: 'file', name: file.name,
                onProgress: (text, percent) => setCardProgress(cardElement, true, text, percent),
            });
            return result.files;
        }, `${label} uploaded.`);
    });

    cardElement.querySelector('.file-reset').addEventListener('click', () =>
        runAction(side, 'Clearing…', {action: 'reset', side}, `${label} cleared.`));
}

/** Show the selected files and enable the buttons. */
function renderFiles(files) {
    state.files = files;
    for (const [side, info] of Object.entries(files)) {
        const cardElement = card(side);
        const type = cardElement.querySelector('.source-type');
        type.hidden = !info;
        type.textContent = info ? TYPE_NAMES[info.type] || info.type : '';
        type.className = 'source-type type-' + (info?.type || 'none');
        cardElement.querySelector('.file-name').textContent = info ? `${info.name} (${formatSize(info.size)})` : 'No file selected';
        cardElement.querySelector('.source-label').textContent = info && info.type !== 'path' ? info.label : '';
        const path = cardElement.querySelector('.folder-path');
        path.hidden = !info?.path;
        path.textContent = path.title = info?.path || '';
        cardElement.querySelector('.file-reset').hidden = !info;
    }
    const both = Boolean(files.master && files.customer);
    $('compareFilesBtn').disabled = !both;
    $('swapFilesBtn').disabled = !(files.master || files.customer);
}

/** Run an api/files.php action that changes the selection. */
function runAction(side, busyText, payload, doneText) {
    return runTask(side, busyText, async () => (await apiRequest('files.php', payload)).files, doneText);
}

async function runTask(side, busyText, task, doneText) {
    const cardElement = side ? card(side) : null;
    if (cardElement) setCardProgress(cardElement, true, busyText);
    try {
        renderFiles(await task());
        message(doneText + (state.files.master && state.files.customer ? ' Click “Compare files”.' : ''));
        if (state.files.master && state.files.customer) $('diffViewer').hidden = true;
    } catch (error) {
        message((side ? (side === 'master' ? 'File A: ' : 'File B: ') : '') + error.message, 'error');
    } finally {
        if (cardElement) setCardProgress(cardElement, false);
        renderFiles(state.files); // restores button states after the card was disabled
    }
}

async function compareFiles() {
    const button = $('compareFilesBtn');
    button.disabled = true;
    button.textContent = 'Comparing…';
    showLoading(`${state.files.master.name} ↔ ${state.files.customer.name}`, {allowCopy: false});
    try {
        const {diff} = await apiRequest('files.php', {action: 'diff'});
        showFileDiff(diff);
        message(diff.type === 'identical' ? 'The files are identical.' : 'Comparison complete — differences are shown below.');
    } catch (error) {
        showError(error.message);
        message(error.message, 'error');
    } finally {
        button.textContent = '⇄ Compare files';
        renderFiles(state.files);
    }
}
