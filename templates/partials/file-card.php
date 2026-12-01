<?php
/**
 * File picker for single-file comparison (File A = MASTER, File B = CUSTOMER).
 *
 * @var \App\Source\Side $side
 * @var bool             $allowServerPaths
 */

use App\Source\Side;

$isMaster = $side === Side::Master;
$title = $isMaster ? 'File A / MASTER' : 'File B / CUSTOMER';
$hint = $isMaster ? 'The reference version' : 'The version to review';
$placeholder = $allowServerPaths
    ? 'D:\\Jobs\\BOM ' . ($isMaster ? 'rev A' : 'rev B') . '.xlsx  or  https://…'
    : 'https://www.dropbox.com/… or a direct file link';
?>
<section class="folder-card file-card" data-side="<?= e($side->value) ?>">
    <div class="source-head">
        <span class="folder-icon"><?= $isMaster ? '📄' : '📝' ?></span>
        <div><h3><?= e($title) ?></h3><p><?= e($hint) ?></p></div>
    </div>

    <div class="source-current">
        <span class="source-type"></span>
        <strong class="file-name"></strong>
        <span class="source-label"></span>
        <code class="folder-path"></code>
        <button type="button" class="btn-text file-reset" hidden>Clear</button>
    </div>

    <div class="source-tabs" role="tablist">
        <button type="button" class="tab active" data-mode="url">File path / URL</button>
        <button type="button" class="tab" data-mode="upload">Upload file</button>
    </div>

    <div class="source-pane" data-pane="url">
        <form class="inline-form file-url-form">
            <input type="text" class="input-url" required spellcheck="false" autocomplete="off" placeholder="<?= e($placeholder) ?>">
            <button type="submit">Use</button>
        </form>
        <p class="hint">
            <?php if ($allowServerPaths): ?>
                A file on this computer, Dropbox folder or network share, or a web link. Tip: Shift + right-click a file → “Copy as path”.
            <?php else: ?>
                A public share link or direct download link.
            <?php endif; ?>
        </p>
    </div>

    <div class="source-pane" data-pane="upload" hidden>
        <label class="drop-zone">
            <input type="file" class="input-file">
            <span>📤 <strong>Choose a file</strong> or drop it here — any format</span>
        </label>
    </div>

    <div class="source-progress" hidden>
        <progress max="100" value="0"></progress>
        <span class="source-progress-text"></span>
    </div>
</section>
