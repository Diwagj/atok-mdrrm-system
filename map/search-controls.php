<div data-place-search class="filter-panel mb-2">
    <label>Search a place or landmark in Atok<input class="form-control" data-place-input data-local-names="atok-local-names" maxlength="120" type="search"></label>
    <datalist id="atok-local-names">
        <?php foreach (array_merge(BARANGAYS, ['Sayangan','Englandad','Sakura Park','Northern Blossom']) as $placeName): ?>
            <option value="<?= h($placeName) ?>"></option>
        <?php endforeach; ?>
    </datalist>
    <button type="button" data-search class="btn btn-primary">Search</button>
    <button type="button" data-reset class="btn btn-outline-secondary">Clear search</button>

<small>Place search by Photon · <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap contributors</a></small>
<p data-place-status role="status"></p>
<div data-place-results class="d-flex flex-wrap gap-2 mb-3"></div>
</div>
