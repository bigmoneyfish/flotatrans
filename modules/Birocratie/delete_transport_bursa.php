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

$id = $_GET['id'] ?? null;
if (!ctype_digit((string)$id)) die("ID invalid");
$id = (int)$id;

$stmt = $conn->prepare("SELECT fisier, data_doc FROM birocratie_transport_scanate_bursa WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();

if (!$doc) {
    header("Location: /flotatrans/Birocratie/index_transport_bursa");
    exit;
}

// Secretara: ștergere permisă doar în primele 7 zile de la data_doc
if ($isSecretary && !$isAdmin) {
    $days_old = (time() - strtotime($doc['data_doc'])) / 86400;
    if ($days_old > 7) {
        http_response_code(403);
        exit('Acces interzis: poți șterge doar documente din ultimele 7 zile.');
    }
}

$filePath = "../../uploads/transport_bursa/" . $doc['fisier'];
if (is_file($filePath)) unlink($filePath);

$stmt = $conn->prepare("DELETE FROM birocratie_transport_scanate_bursa WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();

addLog($conn, "Transport Bursa șters", "ID: $id, Rol: $userRole");

header("Location: /flotatrans/Birocratie/index_transport_bursa?deleted=1");
exit;
