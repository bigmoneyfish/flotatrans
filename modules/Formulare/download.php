<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    exit('ID invalid');
}

$stmt = $conn->prepare("SELECT id, denumire, fisier, tip_mime, doar_admin FROM formulare_uploads WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;
if (!$row) {
    http_response_code(404);
    exit('Fișier inexistent');
}

// Restricție: non-admin nu poate descărca documente marcate doar_admin
if ($row['doar_admin'] && !$isAdmin) {
    http_response_code(403);
    exit('Acces interzis');
}

$baseDir = realpath(__DIR__ . '/../../uploads/formulare');
$filePath = $baseDir . DIRECTORY_SEPARATOR . $row['fisier'];

if (!$baseDir || !is_file($filePath)) {
    http_response_code(404);
    exit('Fișier lipsă');
}

$downloadName = preg_replace('/[^a-zA-Z0-9 _\-\.]+/u', '', $row['denumire']);
if ($downloadName === '') $downloadName = 'Formular';

$ext = strtolower(pathinfo($row['fisier'], PATHINFO_EXTENSION));
if ($ext) {
    $dnLower = strtolower($downloadName);
    $suffix = ".{$ext}";
    if (substr($dnLower, -strlen($suffix)) !== $suffix) {
        $downloadName .= $suffix;
    }
}

$mime = $row['tip_mime'] ?: 'application/octet-stream';
header('Content-Description: File Transfer');
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
readfile($filePath);
exit;
