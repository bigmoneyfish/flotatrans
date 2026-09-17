<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT fisier FROM facturi WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$factura = $stmt->get_result()->fetch_assoc();

if ($factura) {
    $path = $_SERVER['DOCUMENT_ROOT'] . $factura['fisier'];
    if (is_file($path)) @unlink($path);

    $del = $conn->prepare("DELETE FROM facturi WHERE id=?");
    $del->bind_param("i", $id);
    $del->execute();
}

header("Location: /flotatrans/modules/Facturi/index.php?deleted=1");
exit();
