<?php
// Use the correct written address field for the form that includes this picker.


if (!isset($pickerKind, $point)) {
    http_response_code(404);
    exit();
}
$boundary = atokBoundary();
$assetBase = h(rtrim($baseUrl, '/'));
$addressField = $pickerKind === 'incidents' ? 'location' : 'address';
?>
<fieldset class="location-picker mb-3" data-kind="<?= h($pickerKind) ?>" data-type="<?= h($point['incident_type'] ?? '') ?>" data-address-url="https://photon.komoot.io/reverse">
    <legend<?= $pickerKind === 'households' ? ' class="visually-hidden"' : '' ?>><?= $pickerKind === 'households' ? 'Map' : 'Location' ?></legend>
    <?php /* One row of equal buttons above both columns, so nothing is off-centre or out of line. */ ?>
    <div class="picker-toolbar mb-3">
        <button type="button" class="btn btn-outline-secondary" data-locate>Use my current location</button>
        <button type="button" class="btn btn-outline-secondary" data-show-atok disabled>Show all Atok</button>
        <?php if ($pickerKind !== 'households'): ?>
            <button type="button" class="btn btn-outline-secondary" data-clear>Clear pin</button>
        <?php endif; ?>
    </div>
    <div class="row g-3">
        <div class="<?= $pickerKind === 'households' ? 'd-none' : 'col-md-5' ?>">
            <?php if ($pickerKind !== 'households'): ?>
                <label class="d-block mb-2">Written address or nearby landmark
                    <input class="form-control" name="<?= h($addressField) ?>" maxlength="255" value="<?= h($point[$addressField] ?? '') ?>" required />
                </label>
                <p class="small">Enter an address or landmark. You can also mark it on the map.</p>
                <button type="button" class="btn btn-outline-secondary mb-2" data-suggest-address disabled>Suggest address from selected pin</button>
                <?php if ($pickerKind === 'incidents'): ?><small class="d-block">Suggest address sends the selected point to Photon.</small><?php endif; ?>
                <p data-address-status role="status" class="small"></p>
            <?php endif; ?>
                <input type="hidden" data-coordinate="latitude" name="latitude" value="<?= h($point['latitude'] ?? '') ?>">
                <input type="hidden" data-coordinate="longitude" name="longitude" value="<?= h($point['longitude'] ?? '') ?>">
        </div>
        <div class="col-md-7">
            <small class="d-block mb-1">Approximate municipal boundary</small>
            <div data-picker-map aria-label="Select a location in Atok" data-boundary="<?= h(json_encode($boundary)) ?>" data-lat="<?= h($boundary['properties']['opening_view'][0]) ?>" data-lng="<?= h($boundary['properties']['opening_view'][1]) ?>" data-zoom="14" data-min-zoom="8"></div>
            <p data-picker-status role="status" class="small"></p>
            <p data-picker-availability role="status" class="small"></p>
            <noscript>Enter the written address to continue.</noscript>
        </div>
    </div>
</fieldset>
<link rel="stylesheet" href="<?= $assetBase ?>/assets/vendor/leaflet/leaflet.css">
<script src="<?= $assetBase ?>/assets/vendor/leaflet/leaflet.js"></script>
<script src="<?= $assetBase ?>/assets/js/map.js?v=4"></script>
<script src="<?= $assetBase ?>/assets/js/location-picker.js?v=6" defer></script>
