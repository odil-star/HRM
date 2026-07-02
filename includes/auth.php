<?php
declare(strict_types=1);

// ── Session bootstrap ─────────────────────────────────────────────────────

function auth_init(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
}

// ── CSRF ──────────────────────────────────────────────────────────────────

function csrf_token(): string {
    auth_init();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(): void {
    auth_init();
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), $token)) {
        // AJAX-запрос — JSON; обычная форма — редирект
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json')) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
        } else {
            http_response_code(403);
            header('Location: login.php?error=csrf');
        }
        exit;
    }
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

// ── Current user ──────────────────────────────────────────────────────────

function current_user(): ?array {
    auth_init();
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool {
    return current_user() !== null;
}

function is_manager(): bool {
    return (current_user()['role'] ?? '') === 'manager';
}

function is_employee(): bool {
    return (current_user()['role'] ?? '') === 'employee';
}

function is_hr(): bool {
    return (current_user()['role'] ?? '') === 'hr';
}

function is_admin(): bool {
    return (current_user()['role'] ?? '') === 'admin';
}

// ── Guards ────────────────────────────────────────────────────────────────

function require_login(): void {
    auth_init();
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function require_manager(): void {
    require_login();
    if (!is_manager() && !is_admin()) {
        header('Location: my-requests.php');
        exit;
    }
}

function require_hr(): void {
    require_login();
    if (!is_hr()) {
        header('Location: login.php');
        exit;
    }
}

// ── Login / Logout ────────────────────────────────────────────────────────

function login_user(array $user): void {
    auth_init();
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'          => (int)$user['id'],
        'username'    => $user['username'],
        'name'        => $user['name'],
        'role'        => $user['role'],
        'employee_id' => $user['employee_id'] ? (int)$user['employee_id'] : null,
    ];
}

function logout_user(): void {
    auth_init();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
