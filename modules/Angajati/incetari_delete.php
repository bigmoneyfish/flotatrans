<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";
require_once "../../app/logs.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

$id = (int)($_GET['id'] ?? 0);
$angajat_id = (int)($_GET['angajat_id'] ?? 0);

if ($id <= 0 || $angajat_id <= 0) {
    die("Parametri invalizi.");
}

$conn->query("DELETE FROM angajati_incetari WHERE id = $id");
addLog($conn, 'Încetare contract ștearsă', "ID: $id, Angajat ID: $angajat_id");
header("Location: view.php?id=$angajat_id&tab=incetari");
exit;
