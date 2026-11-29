<?php
// Newsletter unsubscribe. GET shows a confirm button (so email link-scanners can't
// unsubscribe people by accident); POST removes the subscriber. Also supports the
// one-click List-Unsubscribe POST that Gmail/Outlook send.

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$token = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? $_POST['t'] ?? ''));
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$state = 'ask';
$email = null;

if (strlen($token) === 32) {
    try {
        ensure_schema();
        $st = db()->prepare('SELECT email FROM subscribers WHERE unsubscribe_token = ?');
        $st->execute([$token]);
        $email = $st->fetchColumn() ?: null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            db()->prepare('DELETE FROM subscribers WHERE unsubscribe_token = ?')->execute([$token]);
            $state = 'done';
        } elseif (!$email) {
            $state = 'gone';
        }
    } catch (Throwable $e) {
        $state = 'error';
    }
} else {
    $state = 'gone';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['List-Unsubscribe'])) {
    http_response_code(200); exit; // one-click from a mail app: no page needed
}

$base = site_base_url();
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Unsubscribe | QT Training</title>
<style>
body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#eef2f7;color:#1d2a3a}
.card{max-width:480px;margin:60px auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 8px 24px rgba(19,41,75,.12)}
.top{background:#13294b;padding:18px 24px}.top img{height:38px;display:block}
.in{padding:26px 28px}h1{font-size:21px;color:#13294b;margin:0 0 10px}p{line-height:1.6}
button{background:#f2b134;color:#13294b;border:0;border-radius:6px;padding:12px 22px;font-weight:bold;font-size:15px;cursor:pointer}
a{color:#1aa39a}
</style></head><body><div class="card">
<div class="top"><img src="<?= $h($base) ?>/assets/logo/logo-white.png" alt="QT Training"></div>
<div class="in">
<?php if ($state === 'ask'): ?>
  <h1>Unsubscribe from QT Training updates?</h1>
  <p><strong><?= $h($email) ?></strong> will stop receiving news and vacancy emails from QT Training.</p>
  <form method="post"><input type="hidden" name="t" value="<?= $h($token) ?>"><button type="submit">Yes, unsubscribe me</button></form>
<?php elseif ($state === 'done'): ?>
  <h1>You're unsubscribed</h1>
  <p>You won't receive any more emails from us. Changed your mind? You can subscribe again on our <a href="<?= $h($base) ?>/news.html">News page</a>.</p>
<?php elseif ($state === 'gone'): ?>
  <h1>Already unsubscribed</h1>
  <p>This email address isn't on our mailing list any more. <a href="<?= $h($base) ?>/">Visit our website</a>.</p>
<?php else: ?>
  <h1>Something went wrong</h1>
  <p>Please try again later, or email <a href="mailto:machel@qttraining.co.za">machel@qttraining.co.za</a> and we'll remove you.</p>
<?php endif; ?>
</div></div></body></html>
