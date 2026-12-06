<div class="row g-2 mb-3">
    <label class="col-md-6">Delivery source
        <select class="form-select" name="source">
            <?php foreach (['Other','Donated','Procured'] as $source): ?>
                <option <?= posted('source') === $source ? 'selected' : '' ?>><?= $source ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="col-md-6">Expiry for tracked deliveries
        <input type="date" class="form-control" name="expiry" value="<?= h(posted('expiry')) ?>">
    </label>
</div>
