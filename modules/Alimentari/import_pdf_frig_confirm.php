<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: /flotatrans/Alimentari/import_pdf_frig");
    exit();
}

$fisierStored   = $_POST['fisier_stored']   ?? '';
$fisierOriginal = $_POST['fisier_original'] ?? '';
$denumireDoc    = trim($_POST['denumire_document'] ?? '') ?: $fisierOriginal;
$rowsPosted     = $_POST['rows'] ?? [];

$userId = $_SESSION['user']['id'];
$inserted = 0;
$skipped  = [];

// coloane suplimentare (auto-migrare, acelasi pattern ca la Carburant)
$need = [
    'statie_denumire'      => "VARCHAR(100) NULL",
    'statie_localitate'    => "VARCHAR(100) NULL",
    'nr_tranzactie_extern' => "VARCHAR(50) NULL",
    'sursa'                => "VARCHAR(20) NULL DEFAULT 'manual'",
    'fisier_sursa'         => "VARCHAR(255) NULL",
    'document_id'          => "INT NULL",
];
foreach ($need as $col => $def) {
    $chk = $conn->query("SHOW COLUMNS FROM alimentari_remorci LIKE '$col'");
    if ($chk && $chk->num_rows === 0) {
        $conn->query("ALTER TABLE alimentari_remorci ADD $col $def");
    }
}

// acelasi tabel de urmarire a documentelor importate ca la Carburant/AdBlue
// (vizibil in Alimentari/facturi.php, doar pentru admin)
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
    VALUES (?, ?, ?, ?, 'alimentari')
");
$stmtDoc->bind_param("sssi", $denumireDoc, $fisierOriginal, $fisierStored, $userId);
$stmtDoc->execute();
$documentId = $conn->insert_id;
$sumaTotalDoc = 0.0;

$chkTva    = $conn->query("SHOW COLUMNS FROM alimentari_remorci LIKE 'are_tva'");
$hasTva    = $chkTva && $chkTva->num_rows > 0;
$chkValuta = $conn->query("SHOW COLUMNS FROM alimentari_remorci LIKE 'valuta'");
$hasValuta = $chkValuta && $chkValuta->num_rows > 0;

foreach ($rowsPosted as $i => $r) {
    if (empty($r['include'])) continue;

    $remorcaId  = (int)($r['remorca_id'] ?? 0);
    $data       = $r['data'] ?? '';
    $litri      = (float)str_replace(',', '.', $r['litri'] ?? 0);
    $pretLitru  = (float)str_replace(',', '.', $r['pret_litru'] ?? 0);
    $tvaVal     = (float)str_replace(',', '.', $r['tva_valoare'] ?? 0);
    $totalCuTva = (float)str_replace(',', '.', $r['total_cu_tva'] ?? 0);
    $nrTranz    = trim($r['nr_tranzactie'] ?? '') ?: null;
    $statieDen  = trim($r['statie_denumire'] ?? '') ?: null;
    $statieLoc  = trim($r['statie_localitate'] ?? '') ?: null;

    if (!$remorcaId)     { $skipped[] = "Rând $i: remorcă neselectată."; continue; }
    if (!$data)          { $skipped[] = "Rând $i: dată lipsă."; continue; }
    if ($litri <= 0)     { $skipped[] = "Rând $i: cantitate invalidă."; continue; }
    if ($pretLitru <= 0) { $skipped[] = "Rând $i: preț invalid."; continue; }

    // DKV emite in RON in exemplele suportate momentan
    $valuta   = 'RON';
    $cursBnr  = 1.0;
    $totalRon = round($totalCuTva * $cursBnr, 2);
    $areTva   = 1;
    $sursa    = 'dkv_pdf';
    $fisierRef = $fisierOriginal ?: $fisierStored;

    if ($hasTva && $hasValuta) {
        $stmt = $conn->prepare("
            INSERT INTO alimentari_remorci
                (remorca_id, data_alimentare, cantitate, pret, ore_tk,
                 are_tva, tva_valoare, total_cu_tva, valuta, curs_bnr, total_ron,
                 statie_denumire, statie_localitate, nr_tranzactie_extern, sursa, fisier_sursa, document_id)
            VALUES (?,?,?,?,NULL, ?,?,?, ?,?,?, ?,?,?,?,?, ?)
        ");
        $stmt->bind_param(
            "isddiddsddsssssi",
            $remorcaId, $data, $litri, $pretLitru,
            $areTva, $tvaVal, $totalCuTva,
            $valuta, $cursBnr, $totalRon,
            $statieDen, $statieLoc, $nrTranz, $sursa, $fisierRef, $documentId
        );
    } elseif ($hasTva) {
        $stmt = $conn->prepare("
            INSERT INTO alimentari_remorci (remorca_id, data_alimentare, cantitate, pret, ore_tk, are_tva, tva_valoare, total_cu_tva, document_id)
            VALUES (?,?,?,?,NULL,?,?,?,?)
        ");
        $stmt->bind_param("isddiddi", $remorcaId, $data, $litri, $pretLitru, $areTva, $tvaVal, $totalCuTva, $documentId);
    } else {
        $stmt = $conn->prepare("
            INSERT INTO alimentari_remorci (remorca_id, data_alimentare, cantitate, pret, ore_tk, document_id)
            VALUES (?,?,?,?,NULL,?)
        ");
        $stmt->bind_param("isddi", $remorcaId, $data, $litri, $pretLitru, $documentId);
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

unset($_SESSION['alim_frig_import_batch']);

$detalii = "Fisier: $fisierOriginal, Denumire: $denumireDoc, Randuri salvate: $inserted";
if ($skipped) $detalii .= ", Sarite: " . count($skipped) . " (" . implode(' | ', array_slice($skipped, 0, 5)) . ")";
addLog($conn, "Import alimentari frig din PDF", $detalii);

$msg = urlencode("$inserted alimentari frig importate din PDF." . ($skipped ? " " . count($skipped) . " randuri sarite (vezi loguri)." : ""));
header("Location: /flotatrans/Alimentari/list?tab=frig&import_msg=$msg");
exit();
