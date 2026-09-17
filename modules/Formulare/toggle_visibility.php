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

$stmt = $conn->prepare("UPDATE formulare_uploads SET doar_admin = IF(doar_admin = 1, 0, 1) WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();

header("Location: index.php");
exit;
