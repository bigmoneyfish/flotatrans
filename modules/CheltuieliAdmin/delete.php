<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("DELETE FROM cheltuieli_admin WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
addLog($conn, 'Cheltuială administrativă ștearsă', "ID: $id");

header("Location: /flotatrans/CheltuieliAdmin/list?deleted=1");
exit();
