<?php
// Keep the submitted contact details on the report, even if the account changes later.

require __DIR__ . '/access.php';
require_once __DIR__ . '/../map/boundary.php';

$staff = $user['role'] === 'staff';
$name = '';
$phone = '';
$source = $staff ? 'Walk-in' : 'Resident';
$type = posted('type');
$area = posted('barangay');
$location = trim(posted('location'));
$description = trim(posted('description'));
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !$staff) {
    $name = $user['full_name'];
    $query = $pdo->prepare('SELECT phone FROM accounts WHERE id=?');
    $query->execute([$user['id']]);
    $phone = (string) $query->fetchColumn();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim(posted('name'));
    $phone = trim(posted('phone'));

    if ($staff) {
        $source = posted('source');
    }
    if ($staff && !in_array($source, ['Phone', 'Walk-in', 'SMS', 'Messenger', 'Radio'], true)) {
        $error = 'Choose a listed intake source.';
    } elseif (!in_array($type, $types, true) || ($area !== '' && !in_array($area, BARANGAYS, true))) {
        $error = 'Choose a listed incident type and barangay.';
    } elseif ($name === '' || mb_strlen($name) > 100 || !validMobileNumber($phone)) {
        $error = 'Enter a contact name and mobile number such as 09123456789 or +639123456789.';
    } elseif (
        $location === '' ||
        mb_strlen($location) > 255 ||
        $description === '' ||
        mb_strlen($description) > 4000
    ) {
        $error = 'Enter a written location (up to 255 characters) and description (up to 4,000).';
    }
    $occurred = posted('occurred_at');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $occurred, new DateTimeZone('Asia/Manila'));
    if ($occurred !== '' && (!$date || $date->format('Y-m-d\TH:i') !== $occurred || $date->getTimestamp() > time())) {
        $error = 'Enter a valid occurrence time in the past (Philippine time).';
    }
    $received = $staff ? posted('received_at') : '';
    $receivedDate = $received === ''
        ? null
        : DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $received, new DateTimeZone('Asia/Manila'));
    if ($received !== '' && (!$receivedDate || $receivedDate->format('Y-m-d\TH:i') !== $received || $receivedDate->getTimestamp() > time())) {
        $error = 'Enter a valid office-received time in the past (Philippine time).';
    }
    $severity = $staff ? trim(posted('severity')) : '';
    $counts = [];
    foreach (['affected_count','injured_count'] as $field) {
        $value = $staff ? posted($field) : '';
        $counts[$field] = $value === '' ? null : filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>2147483647]]);
        if ($counts[$field] === false) $error = 'Enter whole, nonnegative counts or leave unknown counts blank.';
    }
    if (mb_strlen($severity) > 80) $error = 'Limit severity to 80 characters.';
    $lat = trim(posted('latitude'));
    $lng = trim(posted('longitude'));
    $problems = locationErrors($location, $lat, $lng);

    if ($error === '' && $problems) {
        $error = $problems[0];
    }
    $lat = $lat === '' ? null : $lat;
    $lng = $lng === '' ? null : $lng;
    $image = null;
    $mime = null;
    $file = $_FILES['image'] ?? null;

    if ($error === '' && $file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'The image upload failed. Choose a smaller file and try again.';
        } elseif (!is_uploaded_file($file['tmp_name']) || $file['size'] > 2 * 1024 * 1024) {
            $error = 'Choose an image no larger than 2 MiB.';
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            $info = @getimagesize($file['tmp_name']);

            if (
                !$info ||
                $info['mime'] !== $mime ||
                !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            ) {
                $error = 'Choose a valid JPEG, PNG or WebP image.';
            } else {
                $image = file_get_contents($file['tmp_name']);

                if ($image === false) {
                    $error = 'Could not read the uploaded image.';
                }
            }
        }
    }
    if ($error === '') {
        try {
            // Leave space for the other parameters and MySQL protocol headers.
            if ($image !== null) {
                $packetLimit = (int)$pdo->query('SELECT @@SESSION.max_allowed_packet')->fetchColumn();
                if (strlen($image) + 1024 > $packetLimit) {
                    throw new DomainException('This photo exceeds the database upload limit. Choose a smaller photo or submit without one.');
                }
            }
            $pdo->beginTransaction();
            $query = $pdo->prepare(
                'INSERT INTO incidents(submitted_by,source,received_at,contact_name,contact_phone,incident_type,barangay,location,description,latitude,longitude,occurred_at,severity,affected_count,injured_count) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $query->execute([
                $user['id'],
                $source,
                $receivedDate ? $receivedDate->format('Y-m-d H:i:s') : null,
                $name,
                $phone,
                $type,
                $area ?: null,
                $location,
                $description,
                $lat,
                $lng, $date ? $date->format('Y-m-d H:i:s') : null, $severity === '' ? null : $severity,
                $counts['affected_count'], $counts['injured_count']
            ]);
            $id = $pdo->lastInsertId();

            if ($image !== null && $mime !== null) {
                $query = $pdo->prepare(
                    'INSERT INTO incident_images(incident_id,mime,image_data) VALUES(?,?,?)'
                );
                $query->execute([$id, $mime, $image]);
            }
            $pdo->commit();
            go('incidents/view.php?id=' . $id);
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            $driverCode = (int)($exception->errorInfo[1] ?? 0);
            error_log('Incident submission database error: SQLSTATE ' . $exception->getCode() . ', driver ' . $driverCode);
            try {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (PDOException $rollbackError) {
                error_log('Incident submission rollback unavailable: ' . $rollbackError->getCode());
            }
            $error = 'The server could not confirm the save. Check the reports list before submitting again.';

        }
    }
}

$pageTitle = $staff ? 'Record an incident' : 'Report an incident';

require __DIR__ . '/../includes/header.php';
?>
<h1><?= $pageTitle ?></h1>
<?php if ($error): ?><p role="alert"><?= h($error) ?> Choose any attachment again before submitting.</p><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="incident-report-form form-panel workflow-form">
    <?= csrfField() ?>
    <section class="form-section">
        <h2>Reporter and incident</h2>
        <?php if ($staff): ?>
            <label class="d-block mb-2">Received through
                <select class="form-select" name="source"><?php foreach (['Walk-in','Phone','SMS','Messenger','Radio'] as $channel): ?>
                    <option <?= $source === $channel ? 'selected' : '' ?>><?= $channel ?></option>
                <?php endforeach; ?></select>
            </label>
            <label>Reported severity (optional)<input class="form-control" name="severity" maxlength="80" value="<?= h(posted('severity')) ?>"></label>
            <?php foreach (['affected_count'=>'Affected people','injured_count'=>'Injured people'] as $key=>$label): ?>
                <label><?= $label ?> (blank if unknown)<input type="number" min="0" class="form-control" name="<?= $key ?>" value="<?= h(posted($key)) ?>"></label>
            <?php endforeach; ?>
            <label>Time received by the office (optional; Philippine time)
                <input type="datetime-local" class="form-control" name="received_at" value="<?= h(posted('received_at')) ?>">
            </label>
        <?php endif; ?>
        <label>Time incident occurred (optional, Philippine time)<input type="datetime-local" class="form-control" name="occurred_at" value="<?= h(posted('occurred_at')) ?>"></label>
        <label class="d-block mb-2">Contact name<input class="form-control" required maxlength="100" name="name" value="<?= h($name) ?>"></label>
        <label class="d-block mb-2">Mobile number<input class="form-control" required maxlength="13" type="tel" name="phone" value="<?= h($phone) ?>"></label>
        <label class="d-block mb-2">Incident type<select name="type" class="form-select" required>
                <option value="">Choose type</option>
                <?php foreach ($types as $value): ?><option <?= $type === $value ? 'selected' : '' ?>><?= $value ?></option><?php endforeach; ?>
        </select></label>
        <label class="d-block mb-2">Barangay<select class="form-select" name="barangay">
                <option value="">Awaiting confirmation</option>
                <?php foreach (BARANGAYS as $value): ?><option <?= $area === $value ? 'selected' : '' ?>><?= $value ?></option><?php endforeach; ?>
        </select></label>
        <label class="incident-description mb-2">What happened?<textarea class="form-control" name="description" rows="5" required maxlength="4000"><?= h($description) ?></textarea></label>
        <label class="d-block mb-3">Photo (optional, JPEG, PNG or WebP up to 2 MiB)<input type="file" class="form-control" name="image" accept="image/jpeg,image/png,image/webp"></label>
    </section>
    <section class="form-section">
        <h2>Incident location</h2>
        <?php
        $pickerKind = 'incidents';
        $point = ['location' => $location];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $point['latitude'] = posted('latitude');
            $point['longitude'] = posted('longitude');
        }
        require __DIR__ . '/../map/picker.php';
        ?>
    </section>
    <div class="incident-form-actions">
        <button class="btn btn-primary">Submit report</button>
        <a class="btn btn-outline-secondary" href="index.php">Return to reports</a>
    </div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
