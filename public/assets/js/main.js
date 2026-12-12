/**
 * Entry point: read the initial state rendered by PHP and wire up the modules.
 */
import {copySingleFile, initComparison, resetComparison, setCompareEnabled} from './comparison.js';
import {closeDiff, initDiffViewer} from './diff-viewer.js';
import {initFileComparison} from './files.js';
import {initSources} from './sources.js';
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
initModeSwitch();

/** "Compare folders" / "Compare two files" tabs; the choice is kept in the URL hash. */
function initModeSwitch() {
    const tabs = document.querySelectorAll('.mode-tab');
    const setMode = mode => {
        state.mode = mode;
        tabs.forEach(tab => tab.classList.toggle('active', tab.dataset.mode === mode));
        document.getElementById('foldersMode').hidden = mode !== 'folders';
        document.getElementById('filesMode').hidden = mode !== 'files';
        closeDiff();
        history.replaceState(null, '', mode === 'files' ? '#files' : '#');
    };
    tabs.forEach(tab => tab.addEventListener('click', () => setMode(tab.dataset.mode)));
    setMode(location.hash === '#files' ? 'files' : 'folders');
}
