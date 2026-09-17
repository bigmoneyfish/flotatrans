<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

// ADMIN + SECRETARA
$role = $_SESSION['user']['role'] ?? '';
if ($role !== 'admin' && $role !== 'secretara') {
    die("Acces interzis.");
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    die("ID invalid.");
}

// verificăm dacă există cursa
$check = $conn->query("SELECT id FROM curse WHERE id = $id");
if (!$check || $check->num_rows === 0) {
    die("Cursa nu există.");
}

// ștergere
$conn->query("DELETE FROM curse WHERE id = $id");
addLog(
    $conn,
    'cursa_delete',
    'Cursă ștearsă ID=' . $id
);
header("Location: list.php?deleted=1");
exit;
