<div data-place-search class="filter-panel mb-2">
    <div class="place-search-controls">
        <label>Search a place or landmark in Atok<input class="form-control" data-place-input maxlength="120" type="search" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="atok-place-suggestions" autocomplete="off"></label>
        <button type="button" data-search class="btn btn-primary">Search</button>
        <button type="button" data-reset class="btn btn-outline-secondary">Clear search</button>
    </div>
    <p data-place-status role="status" class="place-search-status"></p>
    <div id="atok-place-suggestions" data-place-results class="place-search-results" role="listbox" aria-label="Place suggestions"></div>
<?php
$publicPlaceLabels = json_decode(
    file_get_contents(__DIR__ . '/../assets/data/atok-public-places.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
?>
<script type="application/json" data-map-place-labels><?= json_encode($publicPlaceLabels, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</div>
