<?php
// Verify the saved password hash before opening a new login session.


require __DIR__ . '/includes/session.php';

if ($user || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    go('index.php');
}

$email = trim(posted('email'));
try {
    $query = $pdo->prepare('SELECT id,password_hash,session_version,active FROM accounts WHERE email=?');
    $query->execute([$email]);
    $account = $query->fetch();

    if (!$account) {
        $loginError = 'This email is not enrolled. Contact MDRRMO staff.';
    } elseif (!$account['active']) {
        $loginError = 'This account is inactive. Contact MDRRMO staff for assistance.';
    } elseif (!password_verify(posted('password'), $account['password_hash'])) {
        $loginError = 'Password is incorrect.';
    } else {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $account['id'];
        $_SESSION['version'] = (int)$account['session_version'];
        $_SESSION['token'] = bin2hex(random_bytes(32));
        go('index.php');
    }
} catch (PDOException $exception) {
    error_log('Sign-in check failed: ' . $exception->getMessage());
    $loginError = 'Sign-in is temporarily unavailable. Please try again later.';
}

$_SESSION['login_email'] = $email;
$_SESSION['login_error'] = $loginError;
go('index.php');
