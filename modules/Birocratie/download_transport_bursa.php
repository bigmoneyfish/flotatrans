<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$id = $_GET['id'] ?? null;
if (!ctype_digit($id)) {
    die("ID invalid");
}

$isAdmin = ($_SESSION['user']['role'] === 'admin');

/* ia documentul */
$sql = "
    SELECT t.*
    FROM birocratie_transport_scanate_bursa t
    WHERE t.id = ?
";

if (!$isAdmin) {
    $sql .= " AND t.doar_admin = 0";
}

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();

if (!$doc) {
    die("Document inexistent sau acces interzis");
}

$filePath = __DIR__ . "/../../uploads/transport_bursa/" . $doc['fisier'];

if (!is_file($filePath)) {
    die("Fișierul nu există pe server");
}

/* HEADERS DOWNLOAD */
header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($doc['fisier']) . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($filePath));

/* trimite fișierul */
readfile($filePath);
exit;
