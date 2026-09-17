<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');
if (!$isAdmin) {
    http_response_code(403);
    exit('Acces interzis');
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header("Location: index.php");
    exit;
}

$stmt = $conn->prepare("SELECT fisier FROM formulare_uploads WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res ? $res->fetch_assoc() : null;

if ($row) {
    $baseDir = realpath(__DIR__ . '/../../uploads/formulare');
    if ($baseDir) {
        $filePath = $baseDir . DIRECTORY_SEPARATOR . $row['fisier'];
        if (is_file($filePath)) {
            @unlink($filePath);
        }
    }

    $del = $conn->prepare("DELETE FROM formulare_uploads WHERE id = ?");
    $del->bind_param('i', $id);
    $del->execute();
}

header("Location: index.php");
exit;
