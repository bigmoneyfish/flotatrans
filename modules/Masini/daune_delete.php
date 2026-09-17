<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireAdmin();

$id = $_GET['id'] ?? 0;
$id = (int)$id;

$stmt = $conn->prepare("SELECT * FROM daune_masini WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$dauna = $stmt->get_result()->fetch_assoc();

if (!$dauna) {
    die("Dauna nu există.");
}

$masina_id = (int)$dauna['masina_id'];

// stergem fisierul daca exista
if ($dauna['fisier']) {
    $fs = __DIR__ . "/../.." . str_replace("/flotatrans", "", $dauna['fisier']);
    if (is_file($fs)) {
        @unlink($fs);
    }
}

$del = $conn->prepare("DELETE FROM daune_masini WHERE id = ? LIMIT 1");
$del->bind_param("i", $id);
$del->execute();

header("Location: /flotatrans/modules/Masini/view.php?id=" . $masina_id);
exit();
