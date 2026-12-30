
<?php
require_once __DIR__ . '/init.php';
require_once __DIR__ . '/connect_db.php';

function loginFail($message) {
    $_SESSION['login_error'] = $message;
    header('Location: ' . BASE_URL . '/pages/auth/login.php');
    exit();
}

// Check request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/pages/auth/login.php');
    exit();
}

// Check CSRF token
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    loginFail('Your session expired. Please refresh the page and try again.');
}

// Get form values
$email = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';

if ($email === '' || $password === '') {
    loginFail('Please enter both email and password.');
}

// Check database connection
if (!isset($link) || !$link) {
    error_log('GreenScore: Database connection failed.');
    loginFail('Database connection failed. Please try again later.');
}

try {
    // Find account
    $stmt = mysqli_prepare(
        $link,
        "SELECT id, username, email, password, role
         FROM new_users
         WHERE email = ?"
    );

    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    // Check account and password
    if (!$user || !password_verify($password, $user['password'])) {
        loginFail('Incorrect email or password.');
    }

    // Login successful
    session_regenerate_id(true);

    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['role'] = $user['role'];

    mysqli_close($link);

    header('Location: ' . BASE_URL . '/index.php');
    exit();

} catch (Throwable $e) {
    error_log('GreenScore login error: ' . $e->getMessage());

    loginFail('A server error occurred during login. Please try again.');
}
