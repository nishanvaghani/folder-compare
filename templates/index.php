<?php
/**
 * Main page.
 *
 * @var array<string, mixed> $appState   Initial state for the JavaScript app
 * @var bool                 $allowServerPaths
 */

use App\Source\Side;
use App\View\View;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Folder Comparison & Review</title>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<div class="container">
    <header class="page-header">
        <div>
            <p class="eyebrow">FILE REVIEW WORKSPACE</p>
            <h1>Folder Comparison</h1>
            <p class="muted">Compare two folders, inspect file changes, and selectively copy source files.</p>
        </div>
        <span class="header-icon">⇄</span>
    </header>

    <script id="appState" type="application/json"><?= View::json($appState) ?></script>

    <!-- Mode switch -->
    <nav class="mode-switch" role="tablist" aria-label="Comparison mode">
        <button type="button" class="mode-tab active" data-mode="folders" role="tab">📁 Compare folders</button>
        <button type="button" class="mode-tab" data-mode="files" role="tab">📄 Compare two files</button>
        <button type="button" class="mode-tab" data-mode="history" role="tab">🕘 History</button>
        <label class="user-name" title="Saved with every comparison in History, so others can see who did it">
            Your name <input type="text" id="userName" maxlength="60" placeholder="Type your name" autocomplete="name">
        </label>
    </nav>

    <!-- ===================== History ===================== -->
    <div id="historyMode" hidden>
        <section class="panel" id="historyList">
            <div class="section-heading">
                <div>
                    <h2>History</h2>
                    <p class="muted">Every comparison is saved here automatically: what was compared, by whom, the result,
                        files opened and files copied. Click a row for details, to print the report again or to compare again.</p>
                </div>
                <button type="button" class="btn-secondary" id="historyRefresh">↻ Refresh</button>
            </div>
            <div class="filters">
                <input type="search" id="historySearch" placeholder="Search file, folder, person or note…" aria-label="Search history">
                <div class="filter-chips" role="group" aria-label="Type filter">
                    <button class="chip active" data-history-filter="">All</button>
                    <button class="chip" data-history-filter="folders">📁 Folders</button>
                    <button class="chip" data-history-filter="files">📄 Files</button>
                </div>
                <span id="historyCount" class="muted small"></span>
            </div>
            <div class="table-wrap">
                <table class="history-table">
                    <thead><tr><th>When</th><th>Type</th><th>What was compared</th><th>Result</th><th>By</th></tr></thead>
                    <tbody id="historyRows"><tr><td colspan="5" class="empty">Loading…</td></tr></tbody>
                </table>
            </div>
            <div class="toolbar"><button type="button" class="btn-secondary" id="historyMore" hidden>Show more</button></div>
        </section>

        <section class="panel" id="historyDetail" hidden>
            <div class="section-heading">
                <div>
                    <h2 id="historyTitle"></h2>
                    <p class="muted" id="historyMeta"></p>
                </div>
                <button type="button" class="btn-secondary" id="historyBack">← Back to list</button>
            </div>
            <div id="historyBody"></div>
        </section>
    </div>

    <!-- ===================== Single-file comparison ===================== -->
    <div id="filesMode" hidden>
        <div class="folder-panel">
            <?php foreach (Side::cases() as $side): ?>
                <?php View::render('partials/file-card', ['side' => $side, 'allowServerPaths' => $allowServerPaths]); ?>
            <?php endforeach; ?>
        </div>
        <div class="toolbar">
            <button id="compareFilesBtn" disabled>⇄ Compare files</button>
            <button id="swapFilesBtn" class="btn-secondary" disabled title="Swap File A and File B">⇅ Swap</button>
        </div>
        <div id="filesMessage" class="message" role="status">Choose File A and File B — any format, names may differ.</div>
    </div>

    <!-- ===================== Folder comparison ===================== -->
    <div id="foldersMode">

    <!-- Source pickers -->
    <div class="folder-panel">
        <?php foreach (Side::cases() as $side): ?>
            <?php View::render('partials/source-card', ['side' => $side, 'allowServerPaths' => $allowServerPaths]); ?>
        <?php endforeach; ?>
    </div>

    <!-- Actions and status -->
    <div class="toolbar">
        <button id="compareBtn">↻ Compare folders</button>
        <button id="copyBtn" class="btn-success" disabled>Copy selected files</button>
        <a id="downloadBtn" class="btn-link btn-secondary" hidden href="#">⬇ Download CUSTOMER (.zip)</a>
        <button id="printFolderBtn" class="btn-secondary" disabled title="Printable report of this folder comparison (print or save as PDF)">🖨 Print report</button>
    </div>
    <div id="message" class="message" role="status">Ready. Click “Compare folders” to start.</div>
    <ul id="failures" class="failures" hidden></ul>

    <!-- Summary -->
    <section id="summary" class="summary" hidden>
        <button class="stat" data-filter="same"><strong id="sameCount">0</strong><span>Identical</span></button>
        <button class="stat red" data-filter="different"><strong id="differentCount">0</strong><span>Different</span></button>
        <button class="stat amber" data-filter="missing"><strong id="missingCount">0</strong><span>Missing in destination</span></button>
        <button class="stat blue" data-filter="extra"><strong id="extraCount">0</strong><span>Extra in destination</span></button>
        <button class="stat purple" data-filter="offline" id="offlineTile" hidden><strong id="offlineCount">0</strong><span>Online-only (not downloaded)</span></button>
    </section>

    <div id="offlineNotice" class="offline-notice" hidden>
        <div>
            <strong>☁ <span id="offlineText"></span></strong>
            <p class="muted">These are Dropbox / OneDrive “online-only” files: their content is still in the cloud, so they can't be compared yet.
                Download them here, or right-click the folder in Explorer → “Make available offline”, then compare again.</p>
        </div>
        <button id="hydrateBtn">⬇ Download online-only files &amp; compare</button>
    </div>

    <section class="panel" id="folderResults">
        <h2>Folder structure</h2>
        <p class="muted">Folder differences will appear after comparison.</p>
    </section>

    <!-- File table -->
    <section class="panel">
        <div class="section-heading">
            <div>
                <h2>File comparison</h2>
                <p class="muted">Select missing or different files to copy MASTER over CUSTOMER. System files such as desktop.ini are ignored.</p>
            </div>
            <label class="select-all"><input type="checkbox" id="selectAll"> Select all copyable files</label>
        </div>
        <div class="filters">
            <input type="search" id="search" placeholder="Filter by path…" aria-label="Filter by path">
            <div class="filter-chips" role="group" aria-label="Status filter">
                <button class="chip active" data-filter="all">All</button>
                <button class="chip" data-filter="changes">Changes only</button>
                <button class="chip" data-filter="different">Different</button>
                <button class="chip" data-filter="missing">Missing</button>
                <button class="chip" data-filter="extra">Extra</button>
                <button class="chip" data-filter="offline">Online-only</button>
                <button class="chip" data-filter="same">Identical</button>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Select</th><th>File path</th><th>MASTER size</th><th>CUSTOMER size</th><th>Status / action</th></tr></thead>
                <tbody id="results"><tr><td colspan="5" class="empty">No comparison run yet.</td></tr></tbody>
            </table>
        </div>
    </section>

    </div><!-- /foldersMode -->

    <!-- Diff viewer (shared by both modes) -->
    <section id="diffViewer" class="panel diff-panel" hidden>
        <div class="section-heading">
            <div>
                <h2 id="diffFileName">File differences</h2>
                <p class="muted">MASTER (source) compared with CUSTOMER (destination) · press Esc to close</p>
            </div>
            <div class="viewer-actions">
                <button class="btn-secondary" id="printDiffBtn" disabled title="Printable report of these differences (print or save as PDF)">🖨 Print report</button>
                <button class="btn-secondary" id="closeDiffBtn">Close viewer</button>
            </div>
        </div>
        <div id="diffSummary" class="diff-summary"></div>
        <div class="diff-legend"><span class="legend-add">+ Added in CUSTOMER</span><span class="legend-remove">− Removed from CUSTOMER</span><span>Unchanged context</span></div>
        <div id="diffContent" class="diff-content"></div>
        <div class="diff-actions">
            <button id="copyDiffFile" class="btn-success">Copy MASTER version to CUSTOMER</button>
        </div>
    </section>

    <footer>Folder comparison · Review changes before copying · No destination files are deleted</footer>
</div>
<script type="module" src="assets/js/main.js"></script>
</body>
</html>
