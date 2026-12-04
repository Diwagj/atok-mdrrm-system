<?php
require __DIR__ . '/includes/session.php';
if ($user) go('index.php');
$pageTitle = 'Request a resident account';
$errors = [];
$name = trim(posted('name'));
$email = strtolower(trim(posted('email')));
$phone = trim(posted('phone'));
$area = posted('barangay');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = posted('password');
    if ($name === '' || mb_strlen($name) > 100) $errors['name'] = 'Enter your full name (up to 100 characters).';
    if (!in_array($area, BARANGAYS, true)) $errors['barangay'] = 'Choose your barangay.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) $errors['email'] = 'Enter a complete email address.';
    if (!validMobileNumber($phone)) $errors['phone'] = 'Use 09 or +639 followed by nine digits.';
    if (mb_strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) $errors['password'] = 'Use at least 8 characters and at most 72 bytes.';
    if (posted('confirm') !== $password) $errors['confirm'] = 'Enter the same password again.';
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $bucket = intdiv(time(), 3600);
            $key = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'local');
            $pdo->prepare('DELETE FROM registration_limits WHERE hour_bucket < ?')->execute([$bucket - 1]);
            $pdo->prepare('INSERT INTO registration_limits VALUES(?,?,1) ON DUPLICATE KEY UPDATE attempts=IF(hour_bucket=?,LEAST(attempts+1,21),1), hour_bucket=?')->execute([$key,$bucket,$bucket,$bucket]);
            $q = $pdo->prepare('SELECT attempts FROM registration_limits WHERE network_key=?');
            $q->execute([$key]);
            if ($q->fetchColumn() > 20) {
                $errors['form'] = 'Too many requests from this connection. Try again next hour or contact MDRRMO staff.';
            } else {
                $q = $pdo->prepare('INSERT INTO registration_requests(full_name,barangay,phone,email,password_hash) SELECT ?,?,?,?,? WHERE NOT EXISTS (SELECT 1 FROM accounts WHERE email=?) ON DUPLICATE KEY UPDATE id=id');
                $q->execute([$name,$area,$phone,$email,password_hash($password,PASSWORD_DEFAULT),$email]);
            }
            $pdo->commit();
            if (!$errors) {
                $_SESSION['request_received'] = true;
                go('index.php');
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors['form'] = 'We could not accept the request. Please try again later.';
        }
    }
}
require __DIR__ . '/includes/header.php';
?>
<h1>Request a resident account</h1>
<p>Staff will verify your identity and Atok residency before you can sign in. You can also ask staff to enroll you in person.</p>
<form method="post" class="form-panel">
    <?= csrfField() ?>
    <?php if (isset($errors['form'])): ?><p role="alert"><?= h($errors['form']) ?></p><?php endif; ?>
    <?php foreach (['name'=>'Full name','barangay'=>'Barangay','email'=>'Email','phone'=>'Mobile number','password'=>'Choose a password','confirm'=>'Confirm password'] as $key=>$label): ?>
        <label class="d-block mb-3"><?= h($label) ?>
        <?php if ($key === 'barangay'): ?>
            <select class="form-select" required name="barangay"><option value="">Choose barangay</option>
            <?php foreach (BARANGAYS as $place): ?><option <?= $area === $place ? 'selected' : '' ?>><?= h($place) ?></option><?php endforeach; ?>
            </select>
        <?php else: ?>
            <input class="form-control" required name="<?= $key ?>" type="<?= ['name'=>'text','email'=>'email','phone'=>'tel','password'=>'password','confirm'=>'password'][$key] ?>" value="<?= h(['name'=>$name,'email'=>$email,'phone'=>$phone][$key] ?? '') ?>">
        <?php endif; ?>
        <?php if (isset($errors[$key])): ?><span role="alert"><?= h($errors[$key]) ?></span><?php endif; ?>
        </label>
    <?php endforeach; ?>
    <button class="btn btn-primary">Send request</button>
    <a class="btn btn-outline-secondary" href="index.php">Return to sign in</a>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
