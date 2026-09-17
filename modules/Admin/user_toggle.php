<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$id = $_GET['id'] ?? 0;
$active = $_GET['active'] == 1 ? 1 : 0;

$stmt = $conn->prepare("UPDATE users SET active=? WHERE id=?");
$stmt->bind_param("ii", $active, $id);
$stmt->execute();

header("Location: settings.php?success=Status utilizator actualizat");
exit();
