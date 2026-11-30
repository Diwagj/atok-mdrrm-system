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
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('#record-selection');
    const boxes = Array.from(document.querySelectorAll('input[form="record-selection"]'));
    const all = form.querySelector('#select-records');
    function update() {
        const count = boxes.filter(box => box.checked).length;
        form.elements.selection_count.disabled = false;
        form.elements.selection_count.value = count;
        form.querySelector('span').textContent = count + ' selected';
        form.querySelector('button').disabled = !count;
        all.checked = count > 0 && count === boxes.length;
        all.indeterminate = count > 0 && !all.checked;
    }
    all.onchange = () => { boxes.forEach(box => box.checked = all.checked); update(); };
    boxes.forEach(box => box.onchange = update);
    update();
});
</script>
