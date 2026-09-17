<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole('admin'); // doar admin poate șterge

$id = $_GET['id'] ?? 0;

// pentru log, luăm rapid remorca înainte să o ștergem
$stmtSel = $conn->prepare("SELECT numar_inmatriculare FROM remorci WHERE id=? LIMIT 1");
$stmtSel->bind_param("i", $id);
$stmtSel->execute();
$remorca = $stmtSel->get_result()->fetch_assoc();
$nr = $remorca['numar_inmatriculare'] ?? 'N/A';

$stmt = $conn->prepare("DELETE FROM remorci WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();

addLog($conn, "Remorca stearsa", "ID: $id, Nr: $nr");

header("Location: /flotatrans/Remorci/list?deleted=1");
exit();
