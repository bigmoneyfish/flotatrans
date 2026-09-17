<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$role = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

require "_setup.php";

$linie_id   = (int)($_POST['linie_id']   ?? 0);
$cursa_id   = (int)($_POST['cursa_id']   ?? 0);
$comanda_id = (int)($_POST['comanda_id'] ?? 0);

if ($linie_id <= 0 || $comanda_id <= 0) {
    header("Location: index.php");
    exit;
}

// Verificăm că linia aparține comenzii
$linie = $conn->query("
    SELECT id, comanda_id FROM comenzi_linii WHERE id = $linie_id LIMIT 1
")->fetch_assoc();

if (!$linie || (int)$linie['comanda_id'] !== $comanda_id) {
    header("Location: index.php");
    exit;
}

if ($cursa_id > 0) {
    // Asociere
    $conn->query("
        UPDATE comenzi_linii
        SET cursa_id = $cursa_id, status = 'alocata'
        WHERE id = $linie_id
    ");
    addLog($conn, 'comanda_match', "Linie #$linie_id asociată cu cursa #$cursa_id (comanda #$comanda_id)");
} else {
    // Deconectare
    $conn->query("
        UPDATE comenzi_linii
        SET cursa_id = NULL, status = 'nealocata'
        WHERE id = $linie_id
    ");
    addLog($conn, 'comanda_unmatch', "Linie #$linie_id deconectată (comanda #$comanda_id)");
}

// Recalculăm statusul comenzii
$stats = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'alocata' THEN 1 ELSE 0 END) AS alocate
    FROM comenzi_linii
    WHERE comanda_id = $comanda_id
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

// Dacă match-ul a venit din pagina unei curse, redirecționăm înapoi acolo
$redirect_to_curse = (int)($_POST['redirect_to_curse'] ?? 0);
if ($redirect_to_curse > 0) {
    header("Location: /flotatrans/modules/Curse/view.php?id=$redirect_to_curse&matched=1");
} else {
    header("Location: view.php?id=$comanda_id&matched=1");
}
exit;
