<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    die("ID invalid.");
}

$conn->query("DELETE FROM angajati WHERE id = $id");
header("Location: list.php");
exit;
