<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Memastikan sesi aktif sebelum mengakses data sesi.
 */
function ensure_session_started(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Path dasar aplikasi relatif terhadap dokumen root.
 */
function app_base_path(): string
{
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    if (!is_string($scriptName) || $scriptName === '') {
        return '';
    }

    $dir = str_replace('\\', '/', dirname($scriptName));
    if ($dir === '/' || $dir === '\\' || $dir === '.') {
        return '';
    }

    return rtrim($dir, '/');
}

/**
 * Bangun URL absolut (berbasis path) untuk rute internal.
 */
function app_url(string $path): string
{
    $base = app_base_path();
    $normalized = '/' . ltrim($path, '/');

    if ($base === '') {
        return $normalized;
    }

    return $base . $normalized;
}

function is_logged_in(): bool
{
    ensure_session_started();
    return isset($_SESSION['user_id']);
}

function require_login(): void
{
    ensure_session_started();
    enforce_session_timeout();

    if (is_logged_in()) {
        return;
    }

    $defaultNext = app_url('index.php');
    $next = $_SERVER['REQUEST_URI'] ?? $defaultNext;
    if (!is_string($next) || $next === '' || !str_starts_with($next, '/')) {
        $next = $defaultNext;
    }

    header('Location: ' . app_url('login.php') . '?next=' . rawurlencode($next));
    exit;
}

function attempt_login(string $username, string $password): bool
{
    ensure_session_started();

    $pdo = get_pdo();
    $stmt = $pdo->prepare('SELECT id, username, password_hash, role FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = (string) $user['username'];
    $_SESSION['role'] = isset($user['role']) ? (string) $user['role'] : 'staff';
    $_SESSION['last_active'] = time();

    try {
        $ipAddress = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        if (is_string($ipAddress) && str_contains($ipAddress, ',')) {
            $ipAddress = trim(explode(',', $ipAddress)[0]);
        }
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown device';
        $locationLabel = $_SERVER['HTTP_CF_IPCOUNTRY'] ?? null;
        $location = $locationLabel ? 'Negara: ' . $locationLabel . ' | IP ' . $ipAddress : 'IP ' . $ipAddress;

        $logStmt = $pdo->prepare('INSERT INTO user_login_logs (user_id, ip_address, user_agent, location_label) VALUES (:user_id, :ip, :agent, :location)');
        $logStmt->execute([
            ':user_id' => (int) $user['id'],
            ':ip' => (string) $ipAddress,
            ':agent' => (string) $userAgent,
            ':location' => $location,
        ]);
    } catch (Throwable $loginLogException) {
        error_log('[Auth] Gagal mencatat login: ' . $loginLogException->getMessage());
    }

    return true;
}

function logout(): void
{
    ensure_session_started();

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    session_destroy();
    session_write_close();
}

/**
 * Mengakhiri sesi setelah periode tidak aktif yang panjang untuk keamanan.
 */
function enforce_session_timeout(int $timeout = 1800): void
{
    if (!isset($_SESSION['last_active'])) {
        $_SESSION['last_active'] = time();
        return;
    }

    if ((time() - (int) $_SESSION['last_active']) > $timeout) {
        logout();
        header('Location: ' . app_url('login.php') . '?timeout=1');
        exit;
    }

    $_SESSION['last_active'] = time();
}

function current_user_role(): string
{
    ensure_session_started();
    return $_SESSION['role'] ?? 'staff';
}

function current_username(): string
{
    ensure_session_started();
    return $_SESSION['username'] ?? '';
}

function is_admin(): bool
{
    return current_user_role() === 'admin';
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        echo 'Akses ditolak. Perlu peran admin.';
        exit;
    }
}
