<?php
/**
 * Source picker for one side (MASTER or CUSTOMER).
 *
 * @var \App\Source\Side $side
 * @var bool             $allowServerPaths
 */

use App\Source\Side;

$isMaster = $side === Side::Master;
$card = $isMaster
    ? ['icon' => '📁', 'title' => 'Source / MASTER', 'hint' => 'Files to compare and copy from']
    : ['icon' => '📂', 'title' => 'Destination / CUSTOMER', 'hint' => 'Files that will be reviewed and updated'];
$placeholder = $allowServerPaths
    ? 'D:\\Jobs\\' . $side->label() . '  or  https://www.dropbox.com/...'
    : 'https://www.dropbox.com/... or a direct .zip link';
?>
<section class="folder-card source-card" data-side="<?= e($side->value) ?>">
    <div class="source-head">
        <span class="folder-icon"><?= $card['icon'] ?></span>
        <div><h3><?= e($card['title']) ?></h3><p><?= e($card['hint']) ?></p></div>
    </div>

    <div class="source-current">
        <span class="source-type"></span>
        <span class="source-label"></span>
        <code class="folder-path"></code>
        <button type="button" class="btn-text source-reset" hidden>Reset to configured folder</button>
    </div>

    <div class="source-tabs" role="tablist">
        <button type="button" class="tab active" data-mode="url">Folder path / URL</button>
        <button type="button" class="tab" data-mode="folder">Upload folder</button>
        <button type="button" class="tab" data-mode="zip">Upload ZIP</button>
    </div>

    <div class="source-pane" data-pane="url">
        <form class="inline-form url-form">
            <input type="text" class="input-url" required spellcheck="false" autocomplete="off" placeholder="<?= e($placeholder) ?>">
            <button type="submit">Use</button>
        </form>
        <p class="hint">
            <?php if ($allowServerPaths): ?>
                Paste a local or network folder (e.g. <code>C:\Users\you\Dropbox\Customer\Job</code>, <code>\\server\share\Job</code>),
                a local .zip file, or a web link. Tip: in Explorer, Shift + right-click a folder → “Copy as path”.
            <?php else: ?>
                Dropbox and Google Drive <em>file</em> share links are converted automatically. Folder links must be downloadable as a ZIP.
            <?php endif; ?>
        </p>
    </div>

    <div class="source-pane" data-pane="folder" hidden>
        <label class="drop-zone">
            <input type="file" class="input-folder" webkitdirectory directory multiple>
            <span>📤 <strong>Choose a folder</strong> to upload (all sub-folders included)</span>
        </label>
    </div>

    <div class="source-pane" data-pane="zip" hidden>
        <label class="drop-zone">
            <input type="file" class="input-zip" accept=".zip,application/zip">
            <span>🗜️ <strong>Choose a .zip file</strong> — it will be extracted on the server</span>
        </label>
    </div>

    <div class="source-progress" hidden>
        <progress max="100" value="0"></progress>
        <span class="source-progress-text"></span>
    </div>
</section>
