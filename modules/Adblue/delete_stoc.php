<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

// Permite ștergere pentru admin + secretara
$role = strtolower(trim($_SESSION['user']['role'] ?? ''));
if (!in_array($role, ['admin', 'secretara'], true)) {
    header("Location: /flotatrans/public/no_access.php");
    exit();
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header("Location: /flotatrans/Adblue/stoc_list");
    exit();
}

$stmt = $conn->prepare("SELECT id, cantitate, data_intrare, numar_factura FROM adblue_stoc WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

if (!$row) {
    header("Location: /flotatrans/Adblue/stoc_list?error=not_found");
    exit();
}

// Protecție: nu permitem ștergerea dacă ar rezulta stoc negativ
$total_stoc = (float)($conn->query("SELECT IFNULL(SUM(cantitate),0) AS t FROM adblue_stoc")->fetch_assoc()['t'] ?? 0);
$total_consum = (float)($conn->query("SELECT IFNULL(SUM(cantitate),0) AS c FROM adblue_consum")->fetch_assoc()['c'] ?? 0);
$new_available = ($total_stoc - (float)$row['cantitate']) - $total_consum;

if ($new_available < -0.0001) {
    header("Location: /flotatrans/Adblue/stoc_list?error=stoc_negativ");
    exit();
}

$stmt = $conn->prepare("DELETE FROM adblue_stoc WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();

addLog(
    $conn,
    "Stoc AdBlue sters",
    "ID: $id, cantitate: {$row['cantitate']}, data: {$row['data_intrare']}, factura: {$row['numar_factura']}"
);

header("Location: /flotatrans/Adblue/stoc_list?deleted=1");
exit();
