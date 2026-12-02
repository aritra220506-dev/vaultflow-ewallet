<?php
/**
 * Authentication, Session, CSRF, Idempotency & RBAC Helpers
 */

require_once dirname(__DIR__) . '/config/database.php';

function appBasePath(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $envBase = getenv('APP_BASE_PATH');
    if ($envBase !== false && $envBase !== '') {
        $base = '/' . trim($envBase, '/') . '/';
        if ($base === '//') {
            $base = '/';
        }
        return $base;
    }

    $appDir = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: '');
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    if ($docRoot !== '' && str_starts_with(strtolower($appDir), strtolower($docRoot))) {
        $rel = trim(substr($appDir, strlen($docRoot)), '/');
        $base = $rel === '' ? '/' : '/' . $rel . '/';
    } else {
        $base = '/';
    }
    return $base;
}

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => appBasePath(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function appUrl(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return appBasePath() . $clean;
}

function redirect(string $path): never
{
    header('Location: ' . appUrl($path));
    exit;
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function getFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function verifyCsrfToken(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function requireValidCsrf(string $redirectPath): void
{
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Security verification failed (CSRF token mismatch). Please try again.');
        redirect($redirectPath);
    }
}

function idempotencyField(): string
{
    $key = bin2hex(random_bytes(16));
    return '<input type="hidden" name="idempotency_key" value="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '">';
}

function loginUser(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['user_id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['name'] = $user['name'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function logoutUser(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'] ?? '',
            $params['secure'] ?? false,
            $params['httponly'] ?? true
        );
    }
    session_destroy();
}

function currentUser(): ?array
{
    static $cachedUser = false;

    if ($cachedUser !== false) {
        return $cachedUser;
    }

    if (empty($_SESSION['user_id'])) {
        $cachedUser = null;
        return null;
    }

    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT user_id, name, email, mobile_number, role, status,
                bank_name, bank_account_masked, bank_ifsc, upi_id,
                (payment_pin IS NOT NULL) AS has_pin, created_at
         FROM users WHERE user_id = ? LIMIT 1'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        logoutUser();
        $cachedUser = null;
        return null;
    }

    if ($user['status'] === 'blocked') {
        logoutUser();
        session_start();
        setFlash('error', 'Your account has been blocked by an administrator. Contact support for assistance.');
        redirect('login.php');
    }

    $_SESSION['name'] = $user['name'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['role'] = $user['role'];

    $cachedUser = $user;
    return $cachedUser;
}

function requireLogin(): array
{
    $user = currentUser();
    if (!$user) {
        setFlash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
    return $user;
}

function requireCustomer(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'customer') {
        setFlash('warning', 'Redirected to Administrator Panel.');
        redirect('admin/dashboard.php');
    }
    return $user;
}

function requireAdmin(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'admin') {
        setFlash('error', 'Access denied. Administrator privileges required.');
        redirect('customer/dashboard.php');
    }
    return $user;
}
