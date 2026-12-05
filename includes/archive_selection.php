<form id="record-selection" method="post" action="<?= $base ?>/archived.php" class="archive-tabs" data-confirm="<?= h($archiveConfirm ?? 'Archive the selected records?') ?>">
    <?= csrfField() ?>
    <input type="hidden" name="type" value="<?= h($archiveType) ?>">
    <input type="hidden" name="return_list" value="1">
    <input type="hidden" name="return_query" value="<?= h(http_build_query($_GET)) ?>">
    <label><input type="checkbox" id="select-records"> Select all displayed</label>
    <button class="btn btn-outline-secondary" name="action" value="archive">Archive selected</button>
    <input type="hidden" name="selection_count" disabled>
    <span role="status"></span>
</form>
