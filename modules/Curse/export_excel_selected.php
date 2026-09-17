<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

// Citim ID-urile primite
$ids = $_POST['ids'] ?? '';
if (!$ids) {
    die("Nu au fost selectate curse.");
}

$idList = implode(",", array_map('intval', explode(",", $ids)));

$sql = "
    SELECT 
        c.*, 
        s.nume AS sofer, 
        m.numar_inmatriculare AS camion
    FROM curse c
    LEFT JOIN soferi s ON c.sofer_id = s.id
    LEFT JOIN masini m ON c.camion_id = m.id
    WHERE c.id IN ($idList)
    ORDER BY c.data DESC
";

$rez = $conn->query($sql);

// CSV headers
header("Content-Type: text/csv; charset=UTF-8");
header("Content-Disposition: attachment; filename=curse_selectate.csv");

// BOM pentru UTF-8
echo "\xEF\xBB\xBF";

// Deschidem output buffer ca "fișier"
$out = fopen("php://output", "w");

// Antet coloane
fputcsv($out, [
    "Data",
    "Șofer",
    "Camion",
    "Client",
    "Km",
    "Încasare",
    "Cheltuieli"
], ",");

// Randuri
while ($r = $rez->fetch_assoc()) {
    fputcsv($out, [
        $r['data'],
        $r['sofer'],
        $r['camion'],
        $r['client'],
        $r['km'],
        $r['incasare'],
        $r['cheltuieli_suplimentare']
    ], ",");
}

fclose($out);
exit;
