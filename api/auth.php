<?php
// Admin login / logout / session check (replaces Supabase Auth).
// POST {action: "login", email, password} | {action: "logout"} ; GET -> current session

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

start_session();

function session_payload(): ?array {
    if (empty($_SESSION['admin_id'])) return null;
    return [
        'user' => [
            'id' => (string)$_SESSION['admin_id'],
            'email' => $_SESSION['admin_email'],
            'user_metadata' => ['display_name' => $_SESSION['admin_name'] ?? null],
        ],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_out(['session' => session_payload()]);
}

require_same_origin();
$req = read_json_body();
$action = $req['action'] ?? '';

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    session_destroy();
    json_out(['session' => null]);
}

if ($action === 'login') {
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? 'unknown', 0, 64);
    $pdo = db();

    $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < (UTC_TIMESTAMP() - INTERVAL 1 DAY)')->execute();
    $st = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > (UTC_TIMESTAMP() - INTERVAL 15 MINUTE)');
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= 5) {
        json_error('Too many failed attempts. Please wait 15 minutes and try again.', 429);
    }

    $email = strtolower(trim((string)($req['email'] ?? '')));
    $password = (string)($req['password'] ?? '');

    $st = $pdo->prepare('SELECT id, email, display_name, password_hash FROM admin_users WHERE email = ?');
    $st->execute([$email]);
    $user = $st->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $pdo->prepare('INSERT INTO login_attempts (ip) VALUES (?)')->execute([$ip]);
        json_error('Invalid login credentials', 401);
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    $pdo->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);

    // Housekeeping: remove photos no longer used by any post/event/gallery item.
    try { cleanup_unused_uploads(); } catch (Throwable $e) { error_log('QT cleanup: ' . $e->getMessage()); }

    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$user['id'];
    $_SESSION['admin_email'] = $user['email'];
    $_SESSION['admin_name'] = $user['display_name'];
    json_out(['session' => session_payload()]);
}

if ($action === 'change_password') {
    if (empty($_SESSION['admin_id'])) json_error('Not authorised', 401);
    $new = (string)($req['new_password'] ?? '');
    if (strlen($new) < 10) json_error('Password must be at least 10 characters.', 422);
    db()->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['admin_id']]);
    json_out(['ok' => true]);
}

json_error('Unknown action');
