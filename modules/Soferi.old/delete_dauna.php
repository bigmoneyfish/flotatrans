<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

if ($_SESSION['user']['role'] !== 'admin') {
    die("Acces interzis.");
}

$id = $_GET['id'] ?? 0;
$sofer_id = $_GET['sofer'] ?? 0;

$stmt = $conn->prepare("DELETE FROM soferi_daune WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();

addLog($conn, "Dauna stearsa", "ID dauna $id pentru sofer ID $sofer_id");

header("Location: daune?id=$sofer_id&deleted=1");
exit();
