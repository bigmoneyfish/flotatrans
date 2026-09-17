<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole('admin');

$id = $_GET['id'] ?? 0;

// Preluare fișă pentru log
$stmt = $conn->prepare("SELECT * FROM mentenanta WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$fi = $stmt->get_result()->fetch_assoc();

if ($fi) {
    $vehicul = $fi['masina_id'] 
                ? "Camion ID ".$fi['masina_id'] 
                : "Remorcă ID ".$fi['remorca_id'];

    addLog(
        $conn,
        "Fisa mentenanta stearsa",
        "ID: $id, Vehicul: $vehicul, Data: ".$fi['data'].", Cost piese: ".$fi['cost_piese'].", Cost manopera: ".$fi['cost_manopera']
    );
}

$stmt = $conn->prepare("DELETE FROM mentenanta WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();

header("Location: /flotatrans/Mentenanta/list_fise?deleted=1");
exit();
?>
