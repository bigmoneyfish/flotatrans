<?php
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$role = strtolower(trim($_SESSION['user']['role'] ?? ''));
if (!in_array($role, ['admin', 'secretara'], true)) {
    die('Acces interzis');
}

$id = (int)$_GET['id'];
$data = $_GET['data'];

$conn->query("DELETE FROM calendar_curse_manual WHERE id = $id");

header("Location: index.php?data=".$data);
exit;
