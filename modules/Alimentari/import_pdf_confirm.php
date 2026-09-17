<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
require_once "../../app/bnr.php";
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: /flotatrans/Alimentari/import_pdf");
    exit();
}

$fisierStored    = $_POST['fisier_stored']   ?? '';
$fisierOriginal  = $_POST['fisier_original'] ?? '';
$denumireDoc     = trim($_POST['denumire_document'] ?? '') ?: $fisierOriginal;
$rowsPosted      = $_POST['rows'] ?? [];

$userId = $_SESSION['user']['id'];
$inserted = 0;
$skipped  = [];

// coloanele suplimentare trebuie sa existe deja (create la pasul de review),
// dar verificam din nou pentru siguranta daca s-a sarit direct la acest pas
foreach (['alimentari_carburant', 'alimentari_adblue'] as $tbl) {
    $need = [
        'statie_denumire'       => "VARCHAR(100) NULL",
        'statie_localitate'     => "VARCHAR(100) NULL",
        'nr_tranzactie_extern'  => "VARCHAR(50) NULL",
        'sursa'                 => "VARCHAR(20) NULL DEFAULT 'manual'",
        'fisier_sursa'          => "VARCHAR(255) NULL",
        'masina_neidentificata' => "VARCHAR(50) NULL",
        'document_id'           => "INT NULL",
    ];
    foreach ($need as $col => $def) {
        $chk = $conn->query("SHOW COLUMNS FROM $tbl LIKE '$col'");
        if ($chk && $chk->num_rows === 0) {
            $conn->query("ALTER TABLE $tbl ADD $col $def");
        }
    }

    // masina_id trebuie sa accepte NULL - cardurile de rezerva (OPEN 2, OPEN 3 etc.)
    // nu sunt asociate niciunui camion anume
    $colInfo = $conn->query("SHOW COLUMNS FROM $tbl LIKE 'masina_id'")->fetch_assoc();
    if ($colInfo && strtoupper($colInfo['Null']) === 'NO') {
        $conn->query("ALTER TABLE $tbl MODIFY masina_id INT NULL");
    }
    // km_bord la fel - carburantul poate fi importat si fara kilometraj cunoscut
    $colInfo = $conn->query("SHOW COLUMNS FROM $tbl LIKE 'km_bord'")->fetch_assoc();
    if ($colInfo && strtoupper($colInfo['Null']) === 'NO') {
        $conn->query("ALTER TABLE $tbl MODIFY km_bord INT NULL");
    }
}

// tabel de urmarire a documentelor importate (vizibil doar adminilor, in Alimentari/facturi.php)
// - comun cu Adblue/import_pdf_confirm.php si import_pdf_frig_confirm.php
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

// Valoarea totala a documentului = suma TUTUROR randurilor detectate in PDF,
// indiferent daca utilizatorul a debifat unele (duplicate, card neidentificat etc.)
// la revizuire. Randurile debifate tot nu se salveaza in alimentari_carburant/adblue,
// dar factura sursa are aceeasi valoare totala indiferent de ce s-a bifat.
$sumaTotalDoc = 0.0;
foreach ($rowsPosted as $r) {
    $sumaTotalDoc += (float)str_replace(',', '.', $r['total_cu_tva'] ?? 0);
}

foreach ($rowsPosted as $i => $r) {
    if (empty($r['include'])) continue;

    $tip         = ($r['tip'] ?? '') === 'adblue' ? 'adblue' : 'carburant';
    $masinaIdRaw = (int)($r['masina_id'] ?? 0);
    $masinaId    = $masinaIdRaw > 0 ? $masinaIdRaw : null;
    $plateRaw    = trim($r['plate_raw'] ?? '') ?: null;
    // fara camion selectat -> pastram identificatorul cardului (ex. "OPEN 2", card de rezerva)
    $masinaNeid  = $masinaId === null ? $plateRaw : null;
    $data        = $r['data'] ?? '';
    $km          = ($r['km_bord'] ?? '') !== '' ? (int)$r['km_bord'] : null;
    $litri       = (float)str_replace(',', '.', $r['litri'] ?? 0);
    $pretLitru   = (float)str_replace(',', '.', $r['pret_litru'] ?? 0);
    $tvaVal      = (float)str_replace(',', '.', $r['tva_valoare'] ?? 0);
    $totalCuTva  = (float)str_replace(',', '.', $r['total_cu_tva'] ?? 0);
    $nrTranz     = trim($r['nr_tranzactie'] ?? '') ?: null;
    $statieDen   = trim($r['statie_denumire'] ?? '') ?: null;
    $statieLoc   = trim($r['statie_localitate'] ?? '') ?: null;

    if (!$data)          { $skipped[] = "Rand $i: data lipsa."; continue; }
    if ($litri <= 0)     { $skipped[] = "Rand $i: cantitate invalida."; continue; }
    if ($km !== null && $km <= 0) { $km = null; }
    if ($pretLitru <= 0) { $skipped[] = "Rand $i: pret invalid."; continue; }

    // DKV emite in RON in exemplele suportate momentan; daca in viitor apar
    // facturi in alta valuta, se poate extinde parserul sa citeasca valuta
    // per document si sa foloseasca getBnrRate() ca la introducerea manuala.
    $valuta   = 'RON';
    $cursBnr  = 1.0;
    $totalRon = round($totalCuTva * $cursBnr, 2);
    $areTva   = 1;

    $tabel = $tip === 'adblue' ? 'alimentari_adblue' : 'alimentari_carburant';
    $sursa = 'dkv_pdf';
    // pastram numele original al fisierului (contine seria facturii DKV) ca urma de audit
    $fisierRef = $fisierOriginal ?: $fisierStored;

    $stmt = $conn->prepare("
        INSERT INTO $tabel
            (masina_id, data_alimentare, litri, pret_litru, km_bord, introdus_de,
             are_tva, tva_valoare, total_cu_tva, valuta, curs_bnr, total_ron,
             statie_denumire, statie_localitate, nr_tranzactie_extern, sursa, fisier_sursa,
             masina_neidentificata, document_id)
        VALUES (?,?,?,?,?,?, ?,?,?, ?,?,?, ?,?,?,?,?, ?,?)
    ");
    $stmt->bind_param(
        "isddiiiddsddssssssi",
        $masinaId, $data, $litri, $pretLitru, $km, $userId,
        $areTva, $tvaVal, $totalCuTva,
        $valuta, $cursBnr, $totalRon,
        $statieDen, $statieLoc, $nrTranz, $sursa, $fisierRef,
        $masinaNeid, $documentId
    );
    $stmt->execute();
    $inserted++;
}

if ($inserted > 0) {
    $stmtUpd = $conn->prepare("UPDATE alimentari_documente_import SET nr_randuri = ?, total_cu_tva = ? WHERE id = ?");
    $stmtUpd->bind_param("idi", $inserted, $sumaTotalDoc, $documentId);
    $stmtUpd->execute();
} else {
    $conn->query("DELETE FROM alimentari_documente_import WHERE id = " . (int)$documentId);
}

unset($_SESSION['alim_import_batch']);

$detalii = "Fisier: $fisierOriginal, Denumire: $denumireDoc, Randuri salvate: $inserted";
if ($skipped) $detalii .= ", Sarite: " . count($skipped) . " (" . implode(' | ', array_slice($skipped, 0, 5)) . ")";
addLog($conn, "Import alimentari din PDF", $detalii);

$msg = urlencode("$inserted alimentari importate din PDF." . ($skipped ? " " . count($skipped) . " randuri sarite (vezi loguri)." : ""));
header("Location: /flotatrans/Alimentari/list?import_msg=$msg");
exit();
