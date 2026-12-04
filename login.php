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

    $hash = $account['password_hash'] ?? '$2y$10$OWgQaexLhj7fhuAedEC3we7Jk5i7sNvkfTErgEJMiuVIc3lUFNK0u';
    $matches = password_verify(posted('password'), $hash);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $loginError = 'Enter a complete email address.';
    } elseif (posted('password') === '') {
        $loginError = 'Enter your password.';
    } elseif (!$account || !$account['active'] || !$matches) {
        $loginError = 'We could not sign you in. Check your email and password or contact MDRRMO staff.';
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
