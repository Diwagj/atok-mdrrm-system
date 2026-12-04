<?php
// Signed-in users go to their dashboard. Visitors can read the latest published notice.

require __DIR__ . '/includes/session.php';
if ($user) {
    go($user['must_change'] ? 'change_password.php' : 'dashboard/' . $user['role'] . '.php');
}
$loginEmail = is_string($_SESSION['login_email'] ?? null) ? $_SESSION['login_email'] : '';
$error = is_string($_SESSION['login_error'] ?? null) ? $_SESSION['login_error'] : '';
unset($_SESSION['login_email'], $_SESSION['login_error']);

$errors = [];
$name = trim(posted('name'));
$email = strtolower(trim(posted('email')));
$phone = trim(posted('phone'));
$area = posted('barangay');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (posted('action') === 'register' || isset($legacyRegistration))) {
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

$pageTitle = 'Sign in or register';

require __DIR__ . '/includes/header.php';
?>
<h1>Atok MDRRMO Public Information and Services</h1>
<div class="login-page-grid">
    <section class="login-panel" aria-labelledby="sign-in-heading">
        <h2 id="sign-in-heading">Sign in</h2>
        <p>Use your resident or staff account to access this system.</p>
            <?php if ($error): ?>
                <p role="alert"><?= h($error) ?></p>
            <?php endif; ?>
        <?php if (!empty($_SESSION['request_received'])): ?>
            <p role="status">Thank you. Staff review new requests before sign-in. Contact MDRRMO staff for account help.</p>
        <?php unset($_SESSION['request_received']); endif; ?>
        <form method="post" action="login.php">
            <?= csrfField() ?>
            <label class="d-block mb-3">Email<input class="form-control" name="email" type="email" value="<?= h($loginEmail) ?>" required autocomplete="username"></label>
            <label class="d-block mb-3">Password<input class="form-control" name="password" type="password" required autocomplete="current-password"></label>
            <button class="btn btn-primary">Sign in</button>
        </form>
        <a class="btn btn-outline-secondary mt-3" href="#registration">Go to resident registration</a>
        <p class="mt-3 mb-0">Forgot your password? Contact MDRRMO staff to verify your identity and request a temporary password.</p>
        <div class="privacy-notice mt-3">
            <h3 class="h6">Privacy and responsible use</h3>
            <p class="mb-0">Use this system for Atok MDRRMO services. Information you submit, including personal details, is used by the office for incident response and official records. Do not share your password.</p>
        </div>
    </section>
    <section class="login-panel" id="registration" aria-labelledby="registration-title">
        <h2 id="registration-title">Resident registration</h2>
        <p>Enter your details below. MDRRMO staff will verify your residency and link your account to your household before you can sign in.</p>
        <form method="post" action="index.php#registration">
            <input type="hidden" name="action" value="register">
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
            <button class="btn btn-primary">Submit registration request</button>

        </form>
    </section>
</div>
<aside class="public-info mt-3" aria-label="Emergency information">
        <section class="hotline-panel" aria-labelledby="hotline-heading">
            <h2 class="h4" id="hotline-heading">Emergency hotlines</h2>
            <p class="hotline-notice">For urgent assistance, call the appropriate service directly. Do not wait for an online response.</p>
            <dl class="hotline-list">
                <div>
                    <dt>Municipal DRRM Office</dt>
                    <dd><a href="tel:+639218717244">0921 871 7244</a></dd>
                </div>
                <div>
                    <dt>Atok Municipal Police Station</dt>
                    <dd><a href="tel:+639214801585">0921 480 1585</a> · <a href="tel:+639985987781">0998 598 7781</a></dd>
                </div>
                <div>
                    <dt>Atok Super Health Center</dt>
                    <dd>Globe: <a href="tel:+639542265559">0954 226 5559</a><br>Smart: <a href="tel:+639984674411">0998 467 4411</a></dd>
                </div>
                <div>
                    <dt>Municipal Mayor’s Office</dt>
                    <dd><a href="tel:+639319357993">0931 935 7993</a></dd>
                </div>
                <div>
                    <dt>Atok District Hospital</dt>
                    <dd><a href="tel:+639185006111">0918 500 6111</a></dd>
                </div>
                <div>
                    <dt>BFP Atok Main Station · Sayangan, Paoay</dt>
                    <dd><a href="tel:+639081513371">0908 151 3371</a></dd>
                </div>
                <div>
                    <dt>BFP Atok Sub-Station · Km. 24, Caliking</dt>
                    <dd><a href="tel:+639109706412">0910 970 6412</a></dd>
                </div>
            </dl>
        </section>
</aside>
<?php
$notice = $pdo->query("SELECT title,category,message,published_at FROM announcements WHERE status='Published' AND archived_at IS NULL ORDER BY published_at DESC,id DESC LIMIT 1")->fetch();
?>
<?php if ($notice): ?>
    <section class="login-announcements mt-4" aria-labelledby="notices">
        <h2 id="notices">Latest announcement</h2>
        <article class="mb-3">
            <h3 class="h5"><?= h($notice['title']) ?></h3>
            <p class="mb-1"><?= h($notice['category']) ?> · <?= h($notice['published_at']) ?></p>
            <p><?= nl2br(h($notice['message'])) ?></p>
        </article>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>