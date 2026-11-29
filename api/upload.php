<?php
// Image upload for the admin dashboard (replaces Supabase Storage).
// POST multipart: file, folder (news|events|gallery). Returns {publicUrl}.

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Use POST', 405);
require_same_origin();
if (!is_admin()) json_error('Not authorised', 401);

$folder = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)($_POST['folder'] ?? 'misc'))) ?: 'misc';
$file = $_FILES['file'] ?? null;
if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    json_error($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE ? 'Image is too large.' : 'Upload failed.', 400);
}
if ($file['size'] > 10 * 1024 * 1024) json_error('Image is too large (max 10 MB).', 400);

$allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
    json_error('Only JPG, PNG, WebP or GIF images can be uploaded.', 400);
}

$dir = dirname(__DIR__) . '/uploads/' . $folder;
if (!is_dir($dir) && !mkdir($dir, 0755, true)) json_error('Could not create upload folder.', 500);

$name = time() . '-' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
if (!move_uploaded_file($file['tmp_name'], "$dir/$name")) json_error('Could not save image.', 500);
@chmod("$dir/$name", 0644);

json_out(['publicUrl' => site_base_url() . "/uploads/$folder/$name", 'path' => "$folder/$name"]);
