<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: /flotatrans/Adblue/import_pdf");
    exit();
}

$fisierStored   = $_POST['fisier_stored']   ?? '';
$fisierOriginal = $_POST['fisier_original'] ?? '';
$denumireDoc    = trim($_POST['denumire_document'] ?? '') ?: $fisierOriginal;
$dataFactura    = $_POST['data_factura'] ?? date('Y-m-d');
$numarDocument  = trim($_POST['numar_document'] ?? '') ?: null;
$rowsPosted     = $_POST['rows'] ?? [];

$userId = $_SESSION['user']['id'];
$inserted = 0;
$skipped  = [];

// coloane suplimentare (auto-migrare, acelasi pattern folosit in restul aplicatiei)
$need = [
    'fisier_sursa'    => "VARCHAR(255) NULL",
    'denumire_import' => "VARCHAR(255) NULL",
    'sursa'           => "VARCHAR(20) NULL DEFAULT 'manual'",
    'document_id'     => "INT NULL",
];
foreach ($need as $col => $def) {
    $chk = $conn->query("SHOW COLUMNS FROM adblue_stoc LIKE '$col'");
    if ($chk && $chk->num_rows === 0) {
        $conn->query("ALTER TABLE adblue_stoc ADD $col $def");
    }
}

// acelasi tabel de urmarire a documentelor importate ca la Alimentari (carburant/frig) -
// vizibil unificat in Alimentari/facturi.php (doar admin). Coloana 'modul' spune din ce
// folder de upload face parte fisierul (alimentari_import vs adblue_import).
$conn->query("
    CREATE TABLE IF NOT EXISTS alimentari_documente_import (
        id INT AUTO_INCREMENT PRIMARY KEY,
        denumire VARCHAR(255) NOT NULL,
        fisier_original VARCHAR(255) NULL,
        fisier_stored VARCHAR(255) NOT NULL,
        nr_randuri INT NOT NULL DEFAULT 0,
        total_cu_tva DECIMAL(12,2) NOT NULL DEFAULT 0,
        uploaded_by INT NULL,
        data_upload DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        modul VARCHAR(20) NOT NULL DEFAULT 'alimentari'
    )
");
$chkModul = $conn->query("SHOW COLUMNS FROM alimentari_documente_import LIKE 'modul'");
if ($chkModul && $chkModul->num_rows === 0) {
    $conn->query("ALTER TABLE alimentari_documente_import ADD modul VARCHAR(20) NOT NULL DEFAULT 'alimentari'");
}

$stmtDoc = $conn->prepare("
    INSERT INTO alimentari_documente_import (denumire, fisier_original, fisier_stored, uploaded_by, modul)
    VALUES (?, ?, ?, ?, 'adblue')
");
$stmtDoc->bind_param("sssi", $denumireDoc, $fisierOriginal, $fisierStored, $userId);
$stmtDoc->execute();
$documentId = $conn->insert_id;
$sumaTotalDoc = 0.0;

foreach ($rowsPosted as $i => $r) {
    if (empty($r['include'])) continue;

    $cantitate  = (float)str_replace(',', '.', $r['cantitate'] ?? 0);
    $pretLitru  = (float)str_replace(',', '.', $r['pret_litru'] ?? 0);
    $tvaVal     = (float)str_replace(',', '.', $r['tva_valoare'] ?? 0);
    $totalCuTva = (float)str_replace(',', '.', $r['total_cu_tva'] ?? 0);

    if ($cantitate <= 0) { $skipped[] = "Rând $i: cantitate invalidă."; continue; }
    if ($pretLitru <= 0) { $skipped[] = "Rând $i: preț invalid."; continue; }

    $areTva = $tvaVal > 0 ? 1 : 0;
    if (!$totalCuTva) $totalCuTva = round($cantitate * $pretLitru + $tvaVal, 2);

    $sursa = 'pdf_import';

    $chkTva = $conn->query("SHOW COLUMNS FROM adblue_stoc LIKE 'are_tva'");
    $hasTva = $chkTva && $chkTva->num_rows > 0;

    if ($hasTva) {
        $stmt = $conn->prepare("
            INSERT INTO adblue_stoc
                (cantitate, pret_litru, data_intrare, numar_factura, introdus_de,
                 are_tva, tva_valoare, total_cu_tva, fisier_sursa, denumire_import, sursa, document_id)
            VALUES (?,?,?,?,?, ?,?,?, ?,?,?, ?)
        ");
        $stmt->bind_param(
            "ddssiiddsssi",
            $cantitate, $pretLitru, $dataFactura, $numarDocument, $userId,
            $areTva, $tvaVal, $totalCuTva,
            $fisierOriginal, $denumireDoc, $sursa, $documentId
        );
    } else {
        $stmt = $conn->prepare("
            INSERT INTO adblue_stoc (cantitate, pret_litru, data_intrare, numar_factura, introdus_de, fisier_sursa, denumire_import, sursa, document_id)
            VALUES (?,?,?,?,?,?,?,?,?)
        ");
        $stmt->bind_param(
            "ddssisssi",
            $cantitate, $pretLitru, $dataFactura, $numarDocument, $userId,
            $fisierOriginal, $denumireDoc, $sursa, $documentId
        );
    }
    $stmt->execute();
    $inserted++;
    $sumaTotalDoc += $totalCuTva;
}

if ($inserted > 0) {
    $stmtUpd = $conn->prepare("UPDATE alimentari_documente_import SET nr_randuri = ?, total_cu_tva = ? WHERE id = ?");
    $stmtUpd->bind_param("idi", $inserted, $sumaTotalDoc, $documentId);
    $stmtUpd->execute();
} else {
    $conn->query("DELETE FROM alimentari_documente_import WHERE id = " . (int)$documentId);
}

unset($_SESSION['adblue_import_batch']);

$detalii = "Fișier: $fisierOriginal, Denumire: $denumireDoc, Rânduri salvate: $inserted";
if ($skipped) $detalii .= ", Sărite: " . count($skipped) . " (" . implode(' | ', $skipped) . ")";
addLog($conn, "Import stoc AdBlue din PDF", $detalii);

$msg = urlencode("$inserted intrare(i) în stoc importate din PDF." . ($skipped ? " " . count($skipped) . " rânduri sărite." : ""));
header("Location: /flotatrans/Adblue/stoc_list?import_msg=$msg");
exit();
