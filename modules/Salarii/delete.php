<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$id = $_GET['id'] ?? 0;

if (!$id) {
    header("Location: /flotatrans/Salarii/list?error=invalid_id");
    exit;
}

$stmt = $conn->prepare("DELETE FROM salarii WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
addLog($conn, 'Salariu șters', "ID: $id");

header("Location: /flotatrans/Salarii/list?deleted=1");
exit;
