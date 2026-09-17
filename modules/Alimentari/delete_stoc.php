<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireAdmin();

$id = $_GET['id'] ?? 0;

// verificăm dacă există
$stmt = $conn->prepare("SELECT id FROM adblue_stoc WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

if (!$row) {
    die("Intrarea nu există.");
}

// ștergere
$stmt = $conn->prepare("DELETE FROM adblue_stoc WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();

header("Location: /flotatrans/modules/Adblue/stoc_list.php?deleted=1");
exit();
?>
