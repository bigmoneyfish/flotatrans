<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole('admin'); // doar admin poate șterge

$id = $_GET['id'] ?? 0;

// Preluăm mașina pentru log
$stmt = $conn->prepare("SELECT numar_inmatriculare FROM masini WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$masina = $stmt->get_result()->fetch_assoc();

$stmt = $conn->prepare("DELETE FROM masini WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();

// LOGARE
$numar = $masina['numar_inmatriculare'] ?? 'necunoscut';
addLog($conn, "Masina stearsa", "ID: $id, Nr: $numar");

header("Location: list?deleted=1");
exit();
