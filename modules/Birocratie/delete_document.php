<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$userRole    = $_SESSION['user']['role'] ?? '';
$isAdmin     = ($userRole === 'admin');
$isSecretary = ($userRole === 'secretara');

if (!$isAdmin && !$isSecretary) {
    http_response_code(403);
    exit('Acces interzis');
}

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT fisier, incarcat_la FROM birocratie_documente WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();

if (!$doc) {
    header("Location: /flotatrans/Birocratie/index");
    exit();
}

// Secretara: ștergere permisă doar în primele 7 zile
if ($isSecretary && !$isAdmin) {
    $days_old = (time() - strtotime($doc['incarcat_la'])) / 86400;
    if ($days_old > 7) {
        http_response_code(403);
        exit('Acces interzis: poți șterge doar documente din ultimele 7 zile.');
    }
}

$path = $_SERVER['DOCUMENT_ROOT'] . $doc['fisier'];
if (is_file($path)) @unlink($path);

$stmtDel = $conn->prepare("DELETE FROM birocratie_documente WHERE id=? LIMIT 1");
$stmtDel->bind_param("i", $id);
$stmtDel->execute();

addLog($conn, "Document birocratie șters", "ID: $id, Rol: $userRole");

header("Location: /flotatrans/Birocratie/index?deleted=1");
exit();
