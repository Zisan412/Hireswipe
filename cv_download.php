<?php
require __DIR__ . '/config.php';

$user = require_login();
$uid  = (int)$user['id'];
$role = (string)$user['role'];

$targetUid = (int)($_GET['uid'] ?? $uid);
$kind      = (string)($_GET['type'] ?? 'cv');
$ticketIdx = isset($_GET['idx']) ? (int)$_GET['idx'] : -1;

// Only the owner or a signed-in employer may download a candidate's CV or ticket PDF.
if ($targetUid !== $uid && $role !== 'employer') {
    http_response_code(403);
    exit('Access denied.');
}

$profile = profile_get('employee', $targetUid);
if (!$profile) {
    http_response_code(404);
    exit('User not found');
}

$relPath = '';
$downloadName = 'document.pdf';

if ($kind === 'ticket' && $ticketIdx >= 0) {
    $tickets = json_decode((string)($profile['tickets'] ?? '[]'), true) ?: [];
    $ticket = $tickets[$ticketIdx] ?? null;
    if (!$ticket || empty($ticket['file_path'])) {
        http_response_code(404);
        exit('File not found.');
    }
    $relPath = (string)$ticket['file_path'];
    $downloadName = (string)($ticket['file_name'] ?? 'ticket.pdf');
} else {
    $relPath = (string)($profile['cv_path'] ?? '');
    $downloadName = (string)($profile['cv_original_name'] ?? 'cv.pdf');
}

$baseDir = realpath(UPLOAD_DIR);
$fullPath = $baseDir ? realpath($baseDir . '/' . $relPath) : false;

if (!$baseDir || !$fullPath || !str_starts_with($fullPath, $baseDir) || !is_file($fullPath)) {
    http_response_code(404);
    exit('File not found.');
}

$safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($downloadName)) ?: 'document.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $safeName . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
exit;
