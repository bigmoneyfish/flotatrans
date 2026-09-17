<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    die("Acces interzis.");
}

$id         = (int)($_GET['id'] ?? 0);
$comanda_id = (int)($_GET['comanda_id'] ?? 0);

if ($id <= 0 || $comanda_id <= 0) {
    header("Location: index.php");
    exit;
}

// Verificăm că linia aparține comenzii
$check = $conn->query("SELECT id FROM comenzi_linii WHERE id = $id AND comanda_id = $comanda_id LIMIT 1");
if (!$check || $check->num_rows === 0) {
    header("Location: index.php");
    exit;
}

$conn->query("DELETE FROM comenzi_linii WHERE id = $id");
addLog($conn, 'comanda_linie_delete', "Linie #$id din comanda #$comanda_id ștearsă");

// Recalculăm statusul comenzii
$stats = $conn->query("
    SELECT COUNT(*) AS total,
           SUM(CASE WHEN status = 'alocata' THEN 1 ELSE 0 END) AS alocate
    FROM comenzi_linii WHERE comanda_id = $comanda_id
")->fetch_assoc();

$total   = (int)($stats['total']   ?? 0);
$alocate = (int)($stats['alocate'] ?? 0);

if ($total === 0 || $alocate === 0) {
    $new_status = 'deschisa';
} elseif ($alocate === $total) {
    $new_status = 'completata';
} else {
    $new_status = 'partiala';
}
$conn->query("UPDATE comenzi SET status = '$new_status' WHERE id = $comanda_id");

header("Location: view.php?id=$comanda_id");
exit;
