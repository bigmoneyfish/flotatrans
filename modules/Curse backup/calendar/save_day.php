<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$role = strtolower(trim($_SESSION['user']['role'] ?? ''));
if (!in_array($role, ['admin', 'secretara'], true)) {
    die('Acces interzis');
}

$data = $_POST['data'] ?? date('Y-m-d');
$mode = $_POST['mode'] ?? '';
$uid  = (int)($_SESSION['user']['id'] ?? 0);

$dt = DateTime::createFromFormat('Y-m-d', $data);
if (!$dt || $dt->format('Y-m-d') !== $data) {
    $data = date('Y-m-d');
}

if ($mode === 'notes') {
    $noteCamion = $_POST['note_camion'] ?? [];
    $noteRemorca = $_POST['note_remorca'] ?? [];

    $stmtUpsert = $conn->prepare(
        "INSERT INTO calendar_vehicle_notes (data, tip, ref_id, nota, updated_by)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE nota = VALUES(nota), updated_by = VALUES(updated_by), updated_at = CURRENT_TIMESTAMP"
    );
    $stmtDelete = $conn->prepare("DELETE FROM calendar_vehicle_notes WHERE data = ? AND tip = ? AND ref_id = ?");

    foreach ($noteCamion as $refId => $nota) {
        $refId = (int)$refId;
        $nota = trim((string)$nota);
        $tip = 'camion';
        if ($nota === '') {
            $stmtDelete->bind_param('ssi', $data, $tip, $refId);
            $stmtDelete->execute();
            continue;
        }
        $stmtUpsert->bind_param('ssisi', $data, $tip, $refId, $nota, $uid);
        $stmtUpsert->execute();
    }

    foreach ($noteRemorca as $refId => $nota) {
        $refId = (int)$refId;
        $nota = trim((string)$nota);
        $tip = 'remorca';
        if ($nota === '') {
            $stmtDelete->bind_param('ssi', $data, $tip, $refId);
            $stmtDelete->execute();
            continue;
        }
        $stmtUpsert->bind_param('ssisi', $data, $tip, $refId, $nota, $uid);
        $stmtUpsert->execute();
    }

    header('Location: index.php?data=' . urlencode($data));
    exit;
}

// Save day observations + total cars worked
$observatii = $_POST['observatii'] ?? '';
$totalMasini = $_POST['total_masini_lucrate'] ?? '';
$totalMasini = ($totalMasini === '' ? null : (int)$totalMasini);

// check if exists
$stmtCheck = $conn->prepare("SELECT data FROM calendar_curse_observatii WHERE data = ? LIMIT 1");
$stmtCheck->bind_param('s', $data);
$stmtCheck->execute();
$exists = (bool)$stmtCheck->get_result()->fetch_assoc();

if ($exists) {
    $stmtUpd = $conn->prepare("UPDATE calendar_curse_observatii SET observatii = ?, total_masini_lucrate = ?, updated_by = ? WHERE data = ?");
    $stmtUpd->bind_param('siis', $observatii, $totalMasini, $uid, $data);
    $stmtUpd->execute();
} else {
    $stmtIns = $conn->prepare("INSERT INTO calendar_curse_observatii (data, observatii, total_masini_lucrate, updated_by) VALUES (?, ?, ?, ?)");
    $stmtIns->bind_param('ssii', $data, $observatii, $totalMasini, $uid);
    $stmtIns->execute();
}

header('Location: index.php?data=' . urlencode($data));
exit;
