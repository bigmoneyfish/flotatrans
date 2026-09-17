<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole("admin");

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("
    SELECT ir.*, r.numar_inmatriculare 
    FROM intretinere_remorci ir
    LEFT JOIN remorci r ON ir.remorca_id = r.id
    WHERE ir.id=? LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$rec = $stmt->get_result()->fetch_assoc();

$descr = $rec 
    ? "ID: $id, Remorca: ".$rec['numar_inmatriculare'].", Categorie: ".$rec['categorie'].", Data urmatoare: ".$rec['data_urmatoare_revizie']
    : "ID: $id (nu s-au găsit mai multe detalii)";

$stmt_del = $conn->prepare("DELETE FROM intretinere_remorci WHERE id=? LIMIT 1");
$stmt_del->bind_param("i", $id);
$stmt_del->execute();

addLog($conn, "Intretinere remorci stearsa", $descr);

header("Location: /flotatrans/IntretinereRemorci/list?deleted=1");
exit();
