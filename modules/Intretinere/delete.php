<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole("admin");

$id = $_GET['id'] ?? 0;

// luăm detalii pentru log frumos
$stmt = $conn->prepare("
    SELECT ia.*, m.numar_inmatriculare 
    FROM intretinere_auto ia
    LEFT JOIN masini m ON ia.masina_id = m.id
    WHERE ia.id=? LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$rec = $stmt->get_result()->fetch_assoc();

$descr = $rec 
    ? "ID: $id, Masina: ".$rec['numar_inmatriculare'].", Data urmatoare: ".$rec['data_urmatoare_revizie']
    : "ID: $id (nu s-au găsit mai multe detalii)";

$stmt_del = $conn->prepare("DELETE FROM intretinere_auto WHERE id=? LIMIT 1");
$stmt_del->bind_param("i", $id);
$stmt_del->execute();

addLog($conn, "Intretinere auto stearsa", $descr);

header("Location: /flotatrans/Intretinere/list?deleted=1");
exit();
