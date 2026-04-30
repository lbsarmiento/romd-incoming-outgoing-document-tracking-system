<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json');

Auth::requireLogin();
require_post();
Auth::csrfVerify();

$user_id = (int) Auth::id();

if (!isset($_FILES['profile_picture']) || $_FILES['profile_picture']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'No file uploaded.']);
    exit;
}

$file = $_FILES['profile_picture'];

if ($file['size'] > UPLOAD_MAX_BYTES) {
    echo json_encode(['success' => false, 'message' => 'File is too large.']);
    exit;
}

// Detect real MIME via magic bytes (ignore client-supplied "type").
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime  = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
if ($finfo) {
    finfo_close($finfo);
}

$allowed = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
];

if (!isset($allowed[$mime])) {
    echo json_encode(['success' => false, 'message' => 'Invalid image type.']);
    exit;
}

$ext     = $allowed[$mime];
$rel_dir = '../assets/images/avatars/';
$abs_dir = __DIR__ . '/' . $rel_dir;

if (!is_dir($abs_dir)) {
    @mkdir($abs_dir, 0775, true);
}

$filename  = 'profile_' . bin2hex(random_bytes(8)) . '.' . $ext;
$abs_path  = $abs_dir . $filename;
$db_path   = $rel_dir . $filename;

if (!move_uploaded_file($file['tmp_name'], $abs_path)) {
    echo json_encode(['success' => false, 'message' => 'Error moving uploaded file.']);
    exit;
}

try {
    Database::execute('UPDATE users SET profilepic = ? WHERE id = ?', 'si', [$db_path, $user_id]);
    $_SESSION['profilepic'] = $db_path;

    echo json_encode([
        'success'        => true,
        'message'        => 'Profile picture updated successfully!',
        'new_image_path' => $db_path,
    ]);
} catch (\Throwable $e) {
    @unlink($abs_path);
    error_log('upload_profile_picture DB update failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database update failed.']);
}
