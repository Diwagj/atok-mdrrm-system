<?php
// Add and edit use the same address, contact, and assessment fields.

require __DIR__ . '/household_function.php';
require_once __DIR__ . '/../map/boundary.php';

$editing = isset($_GET['id']);
$id = 0;
$form = [
    'barangay' => '',
    'address' => '',
    'emergency_name' => '',
    'emergency_phone' => '',
    'registry_reason' => 'Monitored',
    'vulnerability' => 'Not assessed',
    'hazard_notes' => ''
];

if ($editing) {
    $id = householdId();
    $form = findHousehold($id);
}
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [];
    foreach (
        [
            'barangay',
            'address',
            'emergency_name',
            'emergency_phone',
            'registry_reason',
            'vulnerability',
            'hazard_notes', 'sitio', 'construction', 'livelihood', 'assets'
        ]
        as $field
    ) {
        $form[$field] = trim(posted($field));
    }
    if (
        !in_array($form['barangay'], BARANGAYS, true) ||
        !in_array($form['registry_reason'], REASONS, true) ||
        !in_array($form['vulnerability'], VULNERABILITY, true)
    ) {
        $error = 'Choose a valid barangay, registry reason and assessment.';
    } elseif (
        $form['address'] === '' ||
        mb_strlen($form['address']) > 255 ||
        $form['emergency_name'] === '' ||
        mb_strlen($form['emergency_name']) > 100 ||
        mb_strlen($form['hazard_notes']) > 500
    ) {
        $error = 'Enter an address and emergency contact name within the field limits.';
    } elseif (!validMobileNumber($form['emergency_phone'])) {
        $error = 'Enter a mobile number starting with 09 or +639 followed by nine digits.';
    }
    $form['assets'] = implode(', ', array_intersect(['Livestock','Pets','Vehicles'], (array)($_POST['assets'] ?? [])));
    if (!in_array($form['construction'], ['', 'Concrete','Semi-concrete','Light materials','Other'], true)) {
        $error = 'Choose a listed construction type.';
    } elseif (mb_strlen($form['sitio']) > 100 || mb_strlen($form['construction']) > 60 || mb_strlen($form['livelihood']) > 120) {
        $error = 'Shorten the additional household details.';
    }
    $lat = trim(posted('latitude'));
    $lng = trim(posted('longitude'));
    $problems = locationErrors($form['address'], $lat, $lng);

    if ($error === '' && $problems) {
        $error = $problems[0];
    }
    $lat = $lat === '' ? null : $lat;
    $lng = $lng === '' ? null : $lng;

    if ($error === '') {
        $values = array_values($form);
        $values[] = $lat;
        $values[] = $lng;

        if ($editing) {
            $query = $pdo->prepare(
                'UPDATE households SET barangay=?,address=?,emergency_name=?,emergency_phone=?,registry_reason=?,vulnerability=?,hazard_notes=?,sitio=?,construction=?,livelihood=?,assets=?,latitude=?,longitude=? WHERE archived_at IS NULL AND id=?'
            );
            $values[] = $id;
        } else {
            $query = $pdo->prepare(
                'INSERT INTO households(barangay,address,emergency_name,emergency_phone,registry_reason,vulnerability,hazard_notes,sitio,construction,livelihood,assets,latitude,longitude) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
        }
        $query->execute($values);

        if (!$editing) {
            $id = $pdo->lastInsertId();
        }
        go('households/view.php?id=' . $id);
    }
}

$pageTitle = $editing ? 'Edit household' : 'Add household';

require __DIR__ . '/../includes/header.php';
?>
<h1><?= h($pageTitle) ?></h1>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<form method="post" class="household-form form-panel workflow-form">
    <?= csrfField() ?>
    <label class="d-block mb-2">Sitio / purok (optional)<input class="form-control" name="sitio" maxlength="100" value="<?= h($form['sitio'] ?? '') ?>"></label>
    <details class="mb-3" <?= $error ? 'open' : '' ?>>
        <summary>Housing, livelihood and evacuation support</summary>
        <label class="d-block">Construction<select class="form-select" name="construction">
            <option value="">Unknown</option>
            <?php foreach (['Concrete','Semi-concrete','Light materials','Other'] as $choice): ?>
                <option <?= ($form['construction'] ?? '') === $choice ? 'selected' : '' ?>><?= h($choice) ?></option>
            <?php endforeach; ?>
        </select></label>
        <label class="d-block">Primary livelihood<input name="livelihood" class="form-control" maxlength="120" value="<?= h($form['livelihood'] ?? '') ?>"></label>
        <?php foreach (['Livestock','Pets','Vehicles'] as $asset): ?>
            <label><input type="checkbox" name="assets[]" value="<?= $asset ?>" <?= str_contains($form['assets'] ?? '',$asset) ? 'checked' : '' ?>> <?= $asset ?></label>
        <?php endforeach; ?>
    </details>
    <div class="d-grid gap-3 align-content-start">
        <section class="form-section">
            <h2>Household address</h2>
            <label class="d-block mb-3">Barangay
                <select class="form-select" name="barangay" required>
                    <option value="">Choose</option>
                    <?php foreach (BARANGAYS as $value): ?>
                        <option <?= $form['barangay'] === $value ? 'selected' : '' ?>><?= h($value) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <fieldset>
                <legend>Location</legend>
                <label class="d-block mb-2">Written address or nearby landmark
                    <input class="form-control" name="address" maxlength="255" value="<?= h($form['address']) ?>" aria-describedby="household-address-help" required>
                </label>
                <p class="small" id="household-address-help">Enter an address or landmark. You can also mark it on the map.</p>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary" data-suggest-address disabled>Suggest address</button>
                    <button type="button" class="btn btn-outline-secondary" data-clear>Clear pin</button>
                </div>
                <p data-address-status role="status" class="small"></p>
            </fieldset>
        </section>
        <section class="form-section">
            <h2>Registry and assistance</h2>
            <label class="d-block mb-3">Registry reason
                <select class="form-select" name="registry_reason" required>
                    <option value="">Choose</option>
                    <?php foreach (REASONS as $value): ?>
                        <option <?= $form['registry_reason'] === $value ? 'selected' : '' ?>><?= h($value) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="d-block mb-3">Manual assistance assessment
                <select class="form-select" name="vulnerability" required>
                    <option value="">Choose</option>
                    <?php foreach (VULNERABILITY as $value): ?>
                        <option <?= $form['vulnerability'] === $value ? 'selected' : '' ?>><?= h($value) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="d-block mb-3">Recorded hazard notes (optional)
                <input class="form-control" name="hazard_notes" maxlength="500" value="<?= h($form['hazard_notes']) ?>">
            </label>
        </section>
    </div>
    <section class="form-section">
        <h2>Emergency contact</h2>
        <label class="d-block mb-3">Emergency contact name
            <input class="form-control" name="emergency_name" maxlength="100" required value="<?= h($form['emergency_name']) ?>">
        </label>
        <label class="d-block mb-3">Emergency contact number
            <input class="form-control" name="emergency_phone" maxlength="13" pattern="(?:09[0-9]{9}|\+639[0-9]{9})" title="Use 09 or +639 followed by nine digits." required value="<?= h($form['emergency_phone']) ?>">
        </label>
        <?php
        $pickerKind = 'households';
        $point = $form;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $point['latitude'] = posted('latitude');
            $point['longitude'] = posted('longitude');
        }
        require __DIR__ . '/../map/picker.php';
        ?>
    </section>
    <div class="household-form-actions">
        <button class="btn btn-primary">Save household</button>
        <a class="btn btn-outline-secondary" href="index.php">Return to registry</a>
    </div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
