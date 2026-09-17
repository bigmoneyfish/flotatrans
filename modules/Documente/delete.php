<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole('admin');

$id = $_GET['id'] ?? 0;

// Preluăm înainte de ștergere pentru log
$stmt = $conn->prepare("SELECT * FROM documente WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();

$stmt = $conn->prepare("DELETE FROM documente WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();

// LOGARE
$tip = $doc['tip'] ?? "necunoscut";
$nr = $doc['numar_document'] ?? "-";
$val = $doc['valoare'] ?? "-";
$exp = $doc['data_expirare'] ?? "-";

$target = $doc['masina_id'] 
            ? "Mașină ID ".$doc['masina_id'] 
            : ($doc['remorca_id'] ? "Remorcă ID ".$doc['remorca_id'] : "Niciuna");

addLog($conn, "Document sters", 
    "ID: $id, Tip: $tip, Nr: $nr, Valoare: $val, Expira: $exp, Asociat: $target"
);

header("Location: /flotatrans/Documente/list?deleted=1");
exit();
?>
