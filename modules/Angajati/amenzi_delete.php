<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

$id = (int)($_GET['id'] ?? 0);
$angajat_id = (int)($_GET['angajat_id'] ?? 0);

if ($id <= 0 || $angajat_id <= 0) {
    die("Parametri invalizi.");
}

$conn->query("DELETE FROM angajati_amenzi WHERE id = $id");
header("Location: view.php?id=$angajat_id&tab=amenzi");
exit;
