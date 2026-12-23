/**
 * Source picker cards: choose MASTER / CUSTOMER by path, URL, folder upload or ZIP upload.
 */
import {apiRequest} from './api.js';
import {IGNORED_FILE, state} from './state.js';
import {initCardTabs, setCardProgress, uploadItems} from './upload.js';
import {$, showMessage} from './utils.js';

const TYPE_NAMES = {default: 'Configured', path: 'Local folder', upload: 'Uploaded', url: 'From URL'};

let busyCount = 0;
let handlers = {onChanged: () => {}, onBusy: () => {}};

/**
 * @param {{onChanged: (side: string, sources: object) => void, onBusy: (busy: boolean) => void}} options
 */
export function initSources(options) {
    handlers = options;
    document.querySelectorAll('.source-card').forEach(initCard);
    renderSources(state.sources);
}

function card(side) {
    return document.querySelector(`.source-card[data-side="${side}"]`);
}

/**
 * History "Compare again": set both sides from saved sources.
 * A saved "Configured" side is restored with reset; any other side by its saved local path.
 * Resolves true when both sides were set.
 */
export async function restoreFolderSources(saved) {
    if (state.sources.customer?.temporary &&
        !confirm('Discard the uploaded CUSTOMER copy? Download it first if you copied files into it.')) {
        return false;
    }
    let ok = true;
    for (const side of ['master', 'customer']) {
        const source = saved[side] || {};
        const payload = source.type === 'default' ? {action: 'reset', side} : {action: 'input', side, value: source.path};
        await runTask(side, 'Opening saved folder…', async () => (await apiRequest('source.php', payload)).sources);
        const now = state.sources[side] || {};
        ok = ok && (source.type === 'default' ? now.type === 'default' : now.path === source.path);
    }
    return ok;
}

function initCard(cardElement) {
    const side = cardElement.dataset.side;
    const find = selector => cardElement.querySelector(selector);

    initCardTabs(cardElement);

    // Folder path / URL
    find('.url-form').addEventListener('submit', event => {
        event.preventDefault();
        const value = find('.input-url').value.trim();
        const isWeb = /^["']?(https?:\/\/|www\.)/i.test(value);
        runTask(side, isWeb ? 'Downloading… large files can take a while.' : 'Opening local path…',
            async () => (await apiRequest('source.php', {action: 'input', side, value})).sources);
    });

    // Uploads
    const folderInput = find('.input-folder');
    folderInput.addEventListener('change', async () => {
        await uploadFiles(side, folderInput.files, false);
        folderInput.value = '';
    });
    const zipInput = find('.input-zip');
    zipInput.addEventListener('change', async () => {
        await uploadFiles(side, zipInput.files, true);
        zipInput.value = '';
    });

    // Reset
    find('.source-reset').addEventListener('click', () => {
        if (side === 'customer' && state.sources.customer?.temporary &&
            !confirm('Discard the uploaded CUSTOMER copy? Download it first if you copied files into it.')) {
            return;
        }
        runTask(side, 'Resetting…', async () => (await apiRequest('source.php', {action: 'reset', side})).sources);
    });
}

/** Show the active source of each side and the CUSTOMER download button. */
function renderSources(sources) {
    state.sources = sources;
    for (const [side, info] of Object.entries(sources)) {
        const cardElement = card(side);
        const type = cardElement.querySelector('.source-type');
        type.textContent = TYPE_NAMES[info.type] || info.type;
        type.className = 'source-type type-' + info.type;
        cardElement.querySelector('.source-label').textContent = info.type === 'default' ? '' : info.label;

        const path = cardElement.querySelector('.folder-path');
        path.hidden = !info.path;
        path.textContent = info.path ? info.path + (info.exists ? '' : '  (not found)') : '';
        path.title = path.textContent;
        cardElement.querySelector('.source-reset').hidden = info.type === 'default';
    }

    const download = $('downloadBtn');
    download.hidden = !sources.customer?.temporary;
    download.href = 'api/download.php?side=customer&token=' + encodeURIComponent(state.csrf);
}

/* ---------- Busy state / progress ---------- */

function setProgress(side, busy, text = '', percent = null) {
    setCardProgress(card(side), busy, text, percent);
}

/** Run an action that changes a source; task() resolves with the new sources. */
async function runTask(side, busyText, task) {
    busyCount++;
    handlers.onBusy(true);
    setProgress(side, true, busyText);
    try {
        const sources = await task();
        renderSources(sources);
        handlers.onChanged(side, sources);
    } catch (error) {
        showMessage(`${side.toUpperCase()}: ${error.message}`, 'error');
    } finally {
        setProgress(side, false);
        busyCount--;
        if (busyCount === 0) handlers.onBusy(false);
    }
}

/* ---------- Upload ---------- */

/** Upload a picked folder (isZip=false) or a single .zip (isZip=true). */
async function uploadFiles(side, fileList, isZip) {
    const files = Array.from(fileList || []);
    if (!files.length) return;

    // Folder uploads report "PickedFolder/sub/file.txt": drop the picked folder name.
    const folderName = isZip ? files[0].name : (files[0].webkitRelativePath || '').split('/')[0] || 'folder';
    const items = files
        .map(file => ({
            file,
            path: isZip ? file.name : (file.webkitRelativePath || file.name).split('/').slice(1).join('/') || file.name,
        }))
        .filter(item => !IGNORED_FILE.test(item.path.split('/').pop()));

    if (!items.length) {
        showMessage(`${side.toUpperCase()}: the selected folder contains no files.`, 'error');
        return;
    }
    await runTask(side, 'Starting upload…', async () => {
        const result = await uploadItems({
            side, items, target: 'folder', isZip, name: folderName,
            onProgress: (text, percent) => setProgress(side, true, text, percent),
        });
        return result.sources;
    });
}
