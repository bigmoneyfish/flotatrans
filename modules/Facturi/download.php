<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT fisier FROM facturi WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$file = $stmt->get_result()->fetch_assoc();

if (!$file) die("Fișier inexistent.");

$path = $_SERVER['DOCUMENT_ROOT'] . $file['fisier'];

if (!file_exists($path)) die("Fișierul nu există pe server.");

header("Content-Type: application/octet-stream");
header("Content-Disposition: attachment; filename=" . basename($path));
header("Content-Length: " . filesize($path));

readfile($path);
exit();
