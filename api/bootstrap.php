<?php
// Shared setup for every API endpoint: config, DB connection, session,
// JSON helpers, and the table rules that replace Supabase row-level security.

declare(strict_types=1);

if (!is_file(__DIR__ . '/config.php')) {
    http_response_code(503);
    header('Content-Type: application/json');
    echo json_encode(['error' => ['message' => 'Site not installed yet. Run api/install.php first.']]);
    exit;
}
$CONFIG = require __DIR__ . '/config.php';

date_default_timezone_set('UTC');

function db(): PDO {
    static $pdo = null;
    global $CONFIG;
    if ($pdo === null) {
        $dsn = "mysql:host={$CONFIG['db_host']};dbname={$CONFIG['db_name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $CONFIG['db_user'], $CONFIG['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('qt_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function is_admin(): bool {
    start_session();
    return !empty($_SESSION['admin_id']);
}

function json_out($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error(string $message, int $status = 400, ?string $code = null): void {
    json_out(['error' => ['message' => $message, 'code' => $code]], $status);
}

function read_json_body(): array {
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) return [];
    $data = json_decode($raw, true);
    if (!is_array($data)) json_error('Invalid JSON body');
    return $data;
}

// Writes from the browser must come from this same site (basic CSRF guard).
function require_same_origin(): void {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') return; // same-origin GET/POST from some browsers omit it
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '') !== $host) {
        json_error('Cross-origin request blocked', 403);
    }
}

function uuid4(): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

// Public URL of the site root (the folder that contains /api), as the visitor sees it.
// Uses the requested URL (not the script path) so it stays correct when the site
// is served from a sub-folder through a rewrite (e.g. /new/ behind qttraining.co.za/).
function site_base_url(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/api/x.php', PHP_URL_PATH) ?: '/api/x.php';
    $dir = rtrim(str_replace('\\', '/', dirname(dirname($path))), '/');
    return "$scheme://$host$dir";
}

// Deletes uploaded images that no content row uses any more (e.g. after a post
// is deleted or its photo replaced). Files younger than 10 minutes are kept so an
// upload that is still being saved is never removed.
function cleanup_unused_uploads(): int {
    $root = dirname(__DIR__) . '/uploads';
    if (!is_dir($root)) return 0;
    $refs = '';
    foreach ([['news_posts', 'cover_image_url'], ['events', 'cover_image_url'], ['gallery_images', 'image_url'], ['event_images', 'image_url']] as [$t, $c]) {
        try {
            foreach (db()->query("SELECT `$c` FROM `$t` WHERE `$c` IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $u) $refs .= "\n" . $u;
        } catch (PDOException $e) { return 0; } // never delete if we can't read every table
    }
    $removed = 0;
    foreach (glob($root . '/*/*') ?: [] as $file) {
        if (!is_file($file) || !preg_match('/\.(jpe?g|png|webp|gif)$/i', $file)) continue;
        if (filemtime($file) > time() - 600) continue;
        $rel = basename(dirname($file)) . '/' . basename($file);
        if (strpos($refs, '/uploads/' . $rel) === false && @unlink($file)) $removed++;
    }
    return $removed;
}

/*
 * Table rules. Column types: s=string, i=int, b=bool, d=date, t=datetime.
 * public_select: anon visitors may read; 'published' = only rows with is_published=1.
 * public_insert: columns an anonymous visitor may insert (contact + newsletter forms).
 * Admin (logged in) can do everything on every table.
 */
const TABLES = [
    'courses' => [
        'pk' => 'id',
        'cols' => ['id'=>'s','category'=>'s','title'=>'s','code'=>'s','nqf_level'=>'i','credits'=>'i','description'=>'s','sort_order'=>'i','created_at'=>'t'],
        'public_select' => true,
    ],
    'workshops' => [
        'pk' => 'id',
        'cols' => ['id'=>'s','category'=>'s','title'=>'s','subtitle'=>'s','description'=>'s','sort_order'=>'i','created_at'=>'t'],
        'public_select' => true,
    ],
    'news_posts' => [
        'pk' => 'id',
        'cols' => ['id'=>'s','title'=>'s','slug'=>'s','excerpt'=>'s','body'=>'s','cover_image_url'=>'s','published_at'=>'d','is_published'=>'b','emailed_at'=>'t','created_at'=>'t'],
        'public_select' => 'published',
    ],
    'events' => [
        'pk' => 'id',
        'cols' => ['id'=>'s','title'=>'s','description'=>'s','event_date'=>'d','location'=>'s','cover_image_url'=>'s','status'=>'s','is_published'=>'b','created_at'=>'t'],
        'public_select' => 'published',
    ],
    'event_images' => [
        'pk' => 'id',
        'cols' => ['id'=>'s','event_id'=>'s','image_url'=>'s','caption'=>'s','sort_order'=>'i','created_at'=>'t'],
        'public_select' => true,
    ],
    'testimonials' => [
        'pk' => 'id',
        'cols' => ['id'=>'s','quote'=>'s','author_name'=>'s','author_role'=>'s','company'=>'s','sort_order'=>'i','is_published'=>'b','created_at'=>'t'],
        'public_select' => 'published',
    ],
    'gallery_images' => [
        'pk' => 'id',
        'cols' => ['id'=>'s','image_url'=>'s','caption'=>'s','category'=>'s','sort_order'=>'i','created_at'=>'t'],
        'public_select' => true,
    ],
    'enquiries' => [
        'pk' => 'id',
        'cols' => ['id'=>'s','name'=>'s','email'=>'s','phone'=>'s','message'=>'s','is_read'=>'b','submitted_at'=>'t'],
        'public_insert' => ['name','email','phone','message'],
    ],
    'subscribers' => [
        'pk' => 'id',
        'cols' => ['id'=>'s','email'=>'s','subscribed_at'=>'t'],
        'public_insert' => ['email'],
    ],
    'vacancies' => [
        'pk' => 'id',
        'cols' => ['id'=>'s','title'=>'s','location'=>'s','employment_type'=>'s','description'=>'s','requirements'=>'s','how_to_apply'=>'s','apply_email'=>'s','closing_date'=>'d','is_published'=>'b','emailed_at'=>'t','created_at'=>'t'],
        'public_select' => 'published',
    ],
    'site_settings' => [
        'pk' => 'key',
        'cols' => ['key'=>'s','value'=>'s','updated_at'=>'t'],
        'public_select' => true,
    ],
];

function cast_out(array $row, array $cols): array {
    foreach ($row as $k => $v) {
        if ($v === null || !isset($cols[$k])) continue;
        switch ($cols[$k]) {
            case 'i': $row[$k] = (int)$v; break;
            case 'b': $row[$k] = (bool)(int)$v; break;
            case 't': $row[$k] = gmdate('Y-m-d\TH:i:s\Z', strtotime($v . ' UTC')); break;
            case 'd': $row[$k] = substr((string)$v, 0, 10); break;
        }
    }
    return $row;
}

function cast_in($v, string $type) {
    if ($v === null || $v === '') return $type === 's' ? $v : null;
    switch ($type) {
        case 'i': return is_numeric($v) ? (int)$v : null;
        case 'b': return ($v === true || $v === 1 || $v === '1' || $v === 'true') ? 1 : 0;
        case 'd':
            $ts = strtotime((string)$v);
            return $ts === false ? null : gmdate('Y-m-d', $ts);
        case 't':
            $ts = strtotime((string)$v);
            return $ts === false ? null : gmdate('Y-m-d H:i:s', $ts);
        default: return is_scalar($v) ? (string)$v : json_encode($v);
    }
}

/*
 * Schema upgrades for databases created by an older install.php.
 * Safe to run any number of times (checks before changing anything).
 */
function ensure_schema(): void {
    static $done = false;
    $marker = __DIR__ . '/.schema-v2';
    if ($done || is_file($marker)) { $done = true; return; }
    $pdo = db();
    $has = function (string $table, ?string $col = null) use ($pdo): bool {
        if ($col === null) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
            $st->execute([$table]);
        } else {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $st->execute([$table, $col]);
        }
        return (int)$st->fetchColumn() > 0;
    };
    if (!$has('vacancies')) {
        $sql = file_get_contents(__DIR__ . '/schema.sql');
        if (preg_match('/CREATE TABLE IF NOT EXISTS vacancies.*?;/s', $sql, $m)) $pdo->exec($m[0]);
    }
    if (!$has('news_posts', 'emailed_at')) $pdo->exec('ALTER TABLE news_posts ADD COLUMN emailed_at DATETIME NULL');
    if (!$has('subscribers', 'unsubscribe_token')) {
        $pdo->exec('ALTER TABLE subscribers ADD COLUMN unsubscribe_token CHAR(32) NULL, ADD UNIQUE KEY uq_sub_token (unsubscribe_token)');
    }
    @file_put_contents($marker, date('c'));
    $done = true;
}

/* ---------- Email (uses the hosting's own mail server via PHP mail()) ---------- */

function mail_from_address(): string {
    global $CONFIG;
    if (!empty($CONFIG['mail_from'])) return $CONFIG['mail_from'];
    $host = preg_replace('/^www\./', '', strtolower($_SERVER['HTTP_HOST'] ?? 'qttraining.co.za'));
    $host = preg_replace('/:\d+$/', '', $host);
    return 'noreply@' . $host;
}

function reply_to_address(): string {
    try {
        $v = db()->query("SELECT `value` FROM site_settings WHERE `key` = 'email'")->fetchColumn();
        if ($v && filter_var($v, FILTER_VALIDATE_EMAIL)) return $v;
    } catch (Throwable $e) {}
    return 'machel@qttraining.co.za';
}

/** Sends one HTML + plain-text email. Returns true if the mail server accepted it. */
function send_email(string $to, string $subject, string $html, string $text, array $extraHeaders = []): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $from = mail_from_address();
    $boundary = 'qt_' . bin2hex(random_bytes(8));
    $headers = array_merge([
        'From: QT Training <' . $from . '>',
        'Reply-To: ' . reply_to_address(),
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'X-Mailer: QT Training website',
    ], $extraHeaders);
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
          . chunk_split(base64_encode($text))
          . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
          . chunk_split(base64_encode($html))
          . "--$boundary--\r\n";
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    return @mail($to, $encodedSubject, $body, implode("\r\n", $headers), '-f' . $from);
}
