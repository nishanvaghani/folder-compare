/**
 * Entry point: read the initial state rendered by PHP and wire up the modules.
 */
import {compareFolders, copySingleFile, initComparison, resetComparison, setCompareEnabled} from './comparison.js';
import {closeDiff, initDiffViewer} from './diff-viewer.js';
import {compareSavedFiles, initFileComparison} from './files.js';
import {initHistory, initUserName, loadHistory, openDetail} from './history.js';
import {initSources, restoreFolderSources} from './sources.js';
import {state} from './state.js';

const initial = JSON.parse(document.getElementById('appState').textContent);
state.csrf = initial.csrf;
state.version = initial.version || '';
state.sources = initial.sources;
state.files = initial.files;

initComparison();
initDiffViewer({onCopy: copySingleFile});
initSources({
    onBusy: busy => setCompareEnabled(!busy),
    onChanged: (side, sources) => resetComparison(
        `${side.toUpperCase()} source updated: ${sources[side].label}. Click “Compare folders”.`),
});
initFileComparison();
initUserName();
const setMode = initModeSwitch();
initHistory({
    showMode: setMode,
    compareFolders: async sources => {
        if (await restoreFolderSources(sources)) await compareFolders();
    },
    compareFiles: compareSavedFiles,
});

/** "Compare folders" / "Compare two files" / "History" tabs; the choice is kept in the URL hash. */
function initModeSwitch() {
    const tabs = document.querySelectorAll('.mode-tab');
    const modes = ['folders', 'files', 'history'];
    const setMode = (mode, historyId = null) => {
        state.mode = mode;
        tabs.forEach(tab => tab.classList.toggle('active', tab.dataset.mode === mode));
        for (const m of modes) document.getElementById(m + 'Mode').hidden = mode !== m;
        closeDiff();
        history.replaceState(null, '', mode === 'folders' ? '#' : '#' + mode);
        if (mode === 'history') {
            document.getElementById('historyDetail').hidden = true;
            document.getElementById('historyList').hidden = false;
            loadHistory();
            if (historyId) openDetail(historyId);
        }
    };
    tabs.forEach(tab => tab.addEventListener('click', () => setMode(tab.dataset.mode)));
    const [fromHash, historyId] = location.hash.slice(1).split('/');
    setMode(modes.includes(fromHash) ? fromHash : 'folders', fromHash === 'history' ? historyId : null);
    return setMode;
}
