<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole("admin");

$id = $_GET['id'];

if ($id == $_SESSION['user']['id']) {
    die("Nu poți șterge propriul account.");
}

$stmt = $conn->prepare("DELETE FROM users WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();

addLog($conn, "User șters", "ID: $id");

header("Location: /flotatrans/modules/Admin/users?deleted=1");
exit();
