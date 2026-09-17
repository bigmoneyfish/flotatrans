<?php
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$role = strtolower(trim($_SESSION['user']['role'] ?? ''));
if (!in_array($role, ['admin', 'secretara'], true)) {
    die('Acces interzis');
}

$data = $_POST['data'];
$tip = $_POST['tip'];
$ref = $_POST['referinta'];
$obs = $_POST['observatii'] ?? '';

$stmt = $conn->prepare("
    INSERT INTO calendar_curse_manual (data, tip, referinta, observatii)
    VALUES (?, ?, ?, ?)
");
$stmt->bind_param("ssss", $data, $tip, $ref, $obs);
$stmt->execute();

header("Location: index.php?data=".$data);
exit;
