<?php
// Emails all newsletter subscribers about a published news post or job vacancy.
// POST JSON {type: "news" | "vacancy", id}. Admin only. Each item is emailed once.

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Use POST', 405);
require_same_origin();
if (!is_admin()) json_error('Not authorised', 401);
ensure_schema();
@set_time_limit(600);

$req = read_json_body();
$type = $req['type'] ?? '';
$id = (string)($req['id'] ?? '');
$map = ['news' => 'news_posts', 'vacancy' => 'vacancies'];
if (!isset($map[$type]) || $id === '') json_error('Bad request');
$table = $map[$type];

$st = db()->prepare("SELECT * FROM `$table` WHERE id = ?");
$st->execute([$id]);
$item = $st->fetch();
if (!$item) json_error('Item not found', 404);
if (!(int)$item['is_published']) json_error('Publish it first — only published items are emailed.', 422);
if (!empty($item['emailed_at'])) json_error('This was already emailed to subscribers.', 409);

// Claim the item first so a double-click can never send twice.
$claim = db()->prepare("UPDATE `$table` SET emailed_at = UTC_TIMESTAMP() WHERE id = ? AND emailed_at IS NULL");
$claim->execute([$id]);
if ($claim->rowCount() === 0) json_error('This was already emailed to subscribers.', 409);

// Make sure every subscriber has an unsubscribe token.
foreach (db()->query('SELECT id FROM subscribers WHERE unsubscribe_token IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $sid) {
    db()->prepare('UPDATE subscribers SET unsubscribe_token = ? WHERE id = ?')->execute([bin2hex(random_bytes(16)), $sid]);
}
$subs = db()->query('SELECT email, unsubscribe_token FROM subscribers ORDER BY subscribed_at')->fetchAll();

$base = site_base_url();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

if ($type === 'news') {
    $subject = 'QT Training news: ' . $item['title'];
    $kicker = 'Latest news';
    $summary = $item['excerpt'] ?: mb_strimwidth(strip_tags((string)$item['body']), 0, 400, '…');
    $link = $base . '/news.html';
    $button = 'Read on our website';
    $image = $item['cover_image_url'];
    $metaLine = $item['published_at'] ? date('j F Y', strtotime($item['published_at'])) : '';
} else {
    $subject = 'Job vacancy at QT Training: ' . $item['title'];
    $kicker = "We're hiring";
    $summary = mb_strimwidth((string)$item['description'], 0, 600, '…');
    $link = $base . '/vacancies.html#v-' . $item['id'];
    $button = 'View vacancy & how to apply';
    $image = null;
    $bits = array_filter([$item['employment_type'], $item['location'], $item['closing_date'] ? 'Closes ' . date('j F Y', strtotime($item['closing_date'])) : null]);
    $metaLine = implode(' · ', $bits);
}

$sent = 0; $failed = 0;
foreach ($subs as $s) {
    $unsub = $base . '/api/unsubscribe.php?t=' . $s['unsubscribe_token'];
    $html = '<!doctype html><html><body style="margin:0;background:#eef2f7;font-family:Arial,Helvetica,sans-serif;color:#1d2a3a;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px;">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;">'
        . '<tr><td style="background:#13294b;padding:18px 24px;"><img src="' . $h($base) . '/assets/logo/logo-white.png" alt="QT Training" height="40" style="display:block;height:40px;"></td></tr>'
        . ($image ? '<tr><td><img src="' . $h($image) . '" alt="" width="600" style="display:block;width:100%;max-height:300px;object-fit:cover;"></td></tr>' : '')
        . '<tr><td style="padding:26px 28px 8px;">'
        . '<div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;color:#1aa39a;font-weight:bold;">' . $h($kicker) . '</div>'
        . '<h1 style="font-size:22px;margin:8px 0 6px;color:#13294b;">' . $h($item['title']) . '</h1>'
        . ($metaLine ? '<div style="font-size:13px;color:#6b7a8c;margin-bottom:14px;">' . $h($metaLine) . '</div>' : '')
        . '<p style="font-size:15px;line-height:1.6;margin:0 0 22px;">' . nl2br($h($summary)) . '</p>'
        . '<a href="' . $h($link) . '" style="display:inline-block;background:#f2b134;color:#13294b;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:6px;">' . $h($button) . '</a>'
        . '</td></tr>'
        . '<tr><td style="padding:26px 28px;font-size:12px;color:#6b7a8c;line-height:1.5;border-top:1px solid #e3e8ef;">'
        . 'You are receiving this because you subscribed to updates from QT Training (Pty) Ltd, Tzaneen.<br>'
        . '<a href="' . $h($unsub) . '" style="color:#6b7a8c;">Unsubscribe</a> &middot; <a href="' . $h($base) . '" style="color:#6b7a8c;">qttraining.co.za</a>'
        . '</td></tr></table></td></tr></table></body></html>';
    $text = $kicker . "\n\n" . $item['title'] . "\n" . ($metaLine ? $metaLine . "\n" : '') . "\n" . $summary . "\n\n" . $button . ': ' . $link
        . "\n\n--\nYou subscribed to updates from QT Training (Pty) Ltd.\nUnsubscribe: " . $unsub . "\n";
    $ok = send_email($s['email'], $subject, $html, $text, [
        'List-Unsubscribe: <' . $unsub . '>',
        'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
    ]);
    $ok ? $sent++ : $failed++;
    if (count($subs) > 20) usleep(200000); // be gentle with the hosting mail limits
}

if ($sent === 0 && count($subs) > 0) {
    // Nothing went out: release the claim so she can try again.
    db()->prepare("UPDATE `$table` SET emailed_at = NULL WHERE id = ?")->execute([$id]);
}

json_out(['sent' => $sent, 'failed' => $failed, 'subscribers' => count($subs)]);
