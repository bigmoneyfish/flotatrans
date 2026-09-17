<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    die("Acces interzis.");
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header("Location: index.php");
    exit;
}

$conn->query("DELETE FROM comenzi_linii WHERE comanda_id = $id");
$conn->query("DELETE FROM comenzi WHERE id = $id");

addLog($conn, 'comanda_delete', "Comandă #$id ștearsă împreună cu liniile ei");

header("Location: index.php");
exit;
