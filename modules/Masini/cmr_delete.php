<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireAdmin();

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM asigurare_cmr WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$cmr = $stmt->get_result()->fetch_assoc();

if (!$cmr) {
    die("Polița CMR nu există.");
}

$masina_id = (int)$cmr['masina_id'];

if ($cmr['fisier']) {
    $fs = __DIR__ . "/../.." . str_replace("/flotatrans", "", $cmr['fisier']);
    if (is_file($fs)) {
        @unlink($fs);
    }
}

$del = $conn->prepare("DELETE FROM asigurare_cmr WHERE id = ? LIMIT 1");
$del->bind_param("i", $id);
$del->execute();

header("Location: /flotatrans/modules/Masini/view.php?id=" . $masina_id);
exit();
