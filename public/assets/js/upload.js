/**
 * Chunked browser upload shared by folder and single-file selection.
 * Files are sent in pieces so PHP's upload_max_filesize / max_file_uploads do not apply.
 */
import {apiRequest, withRetry} from './api.js';
import {formatSize} from './utils.js';

/**
 * @param {object} options
 * @param {string} options.side                 'master' | 'customer'
 * @param {{file: File, path: string}[]} options.items
 * @param {'folder'|'file'} options.target
 * @param {boolean} [options.isZip]             extract the uploaded .zip (folder target)
 * @param {string} [options.name]               display name of the upload
 * @param {(text: string, percent: number|null) => void} options.onProgress
 * @returns {Promise<object>} the finish response (includes "sources" and "files")
 */
export async function uploadItems({side, items, target, isZip = false, name = '', onProgress}) {
    const totalBytes = items.reduce((sum, item) => sum + item.file.size, 0) || 1;
    onProgress('Starting upload…', 0);

    const {upload_id: uploadId, chunk_size: chunkSize} =
        await apiRequest('source.php', {action: 'begin', side, target});
    let sent = 0;

    for (const [index, item] of items.entries()) {
        let offset = 0;
        do {
            const chunk = item.file.slice(offset, offset + chunkSize);
            const query = new URLSearchParams({action: 'chunk', upload_id: uploadId, offset, path: item.path});
            await withRetry(() => apiRequest('source.php?' + query, null, chunk));
            offset += chunk.size;
            sent += chunk.size;
            const counter = items.length > 1 ? `${index + 1}/${items.length} · ` : '';
            onProgress(`Uploading ${counter}${formatSize(sent)} of ${formatSize(totalBytes)}`,
                Math.round((sent / totalBytes) * 100));
        } while (offset < item.file.size);
    }

    onProgress(isZip ? 'Extracting ZIP on the server…' : 'Finishing…', null);
    return apiRequest('source.php', {action: 'finish', upload_id: uploadId, zip: isZip, name});
}

/** Show/hide a card's progress bar and disable its controls while busy. */
export function setCardProgress(card, busy, text = '', percent = null) {
    card.classList.toggle('busy', busy);
    card.querySelectorAll('input, button').forEach(element => element.disabled = busy);

    const box = card.querySelector('.source-progress');
    box.hidden = !busy;
    const bar = box.querySelector('progress');
    if (percent === null) bar.removeAttribute('value'); else bar.value = percent;
    box.querySelector('.source-progress-text').textContent = text;
}

/** Wire the tab buttons of a source/file card. */
export function initCardTabs(card) {
    card.querySelectorAll('.tab').forEach(tab => tab.addEventListener('click', () => {
        card.querySelectorAll('.tab').forEach(other => other.classList.toggle('active', other === tab));
        card.querySelectorAll('.source-pane').forEach(pane => pane.hidden = pane.dataset.pane !== tab.dataset.mode);
    }));
}
