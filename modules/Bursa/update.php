<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";
require_once "../../app/logs.php";

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');

// Migrează coloanele din DATE în DATETIME dacă e necesar
$colType = $conn->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bursa_locatii' AND COLUMN_NAME='data_incarcare'")->fetch_row()[0] ?? '';
if (stripos($colType, 'datetime') === false) {
    $conn->query("ALTER TABLE bursa_locatii MODIFY data_incarcare DATETIME DEFAULT NULL");
    $conn->query("ALTER TABLE bursa_locatii MODIFY data_descarcare DATETIME DEFAULT NULL");
}

function normDatetime($v) {
    if (!$v || trim($v) === '') return null;
    $v = trim(str_replace('T', ' ', $v));
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $v)) $v .= ':00';
    return $v;
}

if (!isset($_POST['id'])) {
    die("ID bursă lipsă.");
}

$bursa_id = intval($_POST['id']);
$sofer_id = intval($_POST['sofer_id']);
$camion_id = intval($_POST['camion_id']);
$remorca_id = !empty($_POST['remorca_id']) ? intval($_POST['remorca_id']) : null;
$tip_cursa = $_POST['tip_cursa'];
$observatii_generale = $_POST['observatii_generale'];
$facturat = isset($_POST['facturat']) ? 1 : 0;

$stmt = $conn->prepare("
    UPDATE bursa
    SET sofer_id = ?, camion_id = ?, remorca_id = ?,
        tip_cursa = ?, observatii_generale = ?, facturat = ?
    WHERE id = ?
");

$stmt->bind_param(
    "iiissii",
    $sofer_id,
    $camion_id,
    $remorca_id,
    $tip_cursa,
    $observatii_generale,
    $facturat,
    $bursa_id
);
$stmt->execute();

$existing_ids = [];
$q = $conn->query("SELECT id FROM bursa_locatii WHERE bursa_id = $bursa_id");
while ($row = $q->fetch_assoc()) {
    $existing_ids[] = $row['id'];
}

$posted_ids = [];
$locatii = $_POST['locatii'] ?? [];

foreach ($locatii as $loc) {
    $data_incarcare   = normDatetime($loc['data_incarcare'] ?? '');
    $loc_incarcare    = $loc['loc_incarcare'] ?? null;
    $data_descarcare  = normDatetime($loc['data_descarcare'] ?? '');
    $loc_descarcare   = $loc['loc_descarcare'] ?? null;
    $comanda_nr       = $loc['comanda_nr'] ?? null;
    $observatii       = $loc['observatii'] ?? null;
    $km               = isset($loc['km']) && $loc['km'] !== '' ? (float)$loc['km'] : 0;
    $consum           = isset($loc['consum']) && $loc['consum'] !== '' ? (float)$loc['consum'] : 0;
    $incasare         = ($isAdmin && isset($loc['incasare']) && $loc['incasare'] !== '') ? (float)$loc['incasare'] : 0;
    $are_tva_loc     = ($isAdmin && !empty($loc['are_tva'])) ? 1 : 0;
    $tva_procent_loc = $are_tva_loc ? (float)($loc['tva_procent'] ?? 21) : 0.0;
    $tva_val_loc     = $are_tva_loc ? round($incasare * $tva_procent_loc / 100, 2) : 0.0;
    $inc_cu_tva_loc  = round($incasare + $tva_val_loc, 2);
    $gol1_de_la       = $loc['gol1_de_la'] ?? null;
    $gol1_pana_la     = $loc['gol1_pana_la'] ?? null;
    $gol1_km          = isset($loc['gol1_km']) && $loc['gol1_km'] !== '' ? (float)$loc['gol1_km'] : 0;
    $gol1_consum      = isset($loc['gol1_consum']) && $loc['gol1_consum'] !== '' ? (float)$loc['gol1_consum'] : 0;
    $alte_comentarii  = $loc['alte_comentarii'] ?? null;

    $isEmpty = trim((string)$loc_incarcare) === ''
        && trim((string)$loc_descarcare) === ''
        && trim((string)$comanda_nr) === ''
        && trim((string)$observatii) === ''
        && trim((string)$gol1_de_la) === ''
        && trim((string)$gol1_pana_la) === ''
        && trim((string)$alte_comentarii) === ''
        && (float)$km == 0
        && (float)$consum == 0
        && (float)$incasare == 0
        && (float)$gol1_km == 0
        && (float)$gol1_consum == 0
        && empty($data_incarcare)
        && empty($data_descarcare);

    if ($isEmpty) {
        continue;
    }

    if (!empty($loc['id'])) {
        $loc_id = intval($loc['id']);
        $posted_ids[] = $loc_id;

        if ($isAdmin) {
            // Check TVA columns exist
        static $hasTvaLoc = null;
        if ($hasTvaLoc === null) { $r = $conn->query("SHOW COLUMNS FROM bursa_locatii LIKE 'are_tva'"); $hasTvaLoc = ($r && $r->num_rows > 0); }

        if ($isAdmin && $hasTvaLoc) {
            $upd = $conn->prepare("UPDATE bursa_locatii SET data_incarcare=?, loc_incarcare=?, data_descarcare=?, loc_descarcare=?, comanda_nr=?, observatii=?, gol1_de_la=?, gol1_pana_la=?, gol1_km=?, gol1_consum=?, km=?, consum=?, incasare=?, are_tva=?, tva_valoare=?, incasare_cu_tva=?, alte_comentarii=? WHERE id=? AND bursa_id=?");
            $upd->bind_param("ssssssssdddddiddsii", $data_incarcare, $loc_incarcare, $data_descarcare, $loc_descarcare, $comanda_nr, $observatii, $gol1_de_la, $gol1_pana_la, $gol1_km, $gol1_consum, $km, $consum, $incasare, $are_tva_loc, $tva_val_loc, $inc_cu_tva_loc, $alte_comentarii, $loc_id, $bursa_id);
        } elseif ($isAdmin) {
            $upd = $conn->prepare("UPDATE bursa_locatii SET data_incarcare=?, loc_incarcare=?, data_descarcare=?, loc_descarcare=?, comanda_nr=?, observatii=?, gol1_de_la=?, gol1_pana_la=?, gol1_km=?, gol1_consum=?, km=?, consum=?, incasare=?, alte_comentarii=? WHERE id=? AND bursa_id=?");
            $upd->bind_param("ssssssssddddsii", $data_incarcare, $loc_incarcare, $data_descarcare, $loc_descarcare, $comanda_nr, $observatii, $gol1_de_la, $gol1_pana_la, $gol1_km, $gol1_consum, $km, $consum, $incasare, $alte_comentarii, $loc_id, $bursa_id);
        } else {
            $upd = $conn->prepare("UPDATE bursa_locatii SET data_incarcare=?, loc_incarcare=?, data_descarcare=?, loc_descarcare=?, comanda_nr=?, observatii=?, gol1_de_la=?, gol1_pana_la=?, gol1_km=?, gol1_consum=?, km=?, consum=?, alte_comentarii=? WHERE id=? AND bursa_id=?");
            $upd->bind_param("ssssssssddddsii", $data_incarcare, $loc_incarcare, $data_descarcare, $loc_descarcare, $comanda_nr, $observatii, $gol1_de_la, $gol1_pana_la, $gol1_km, $gol1_consum, $km, $consum, $alte_comentarii, $loc_id, $bursa_id);
        }
        $upd->execute();
    } else {
        if ($isAdmin) {
            $ins = $conn->prepare("
                INSERT INTO bursa_locatii
                (bursa_id, data_incarcare, loc_incarcare, data_descarcare, loc_descarcare,
                 comanda_nr, observatii,
                 gol1_de_la, gol1_pana_la, gol1_km, gol1_consum,
                 km, consum, incasare, are_tva, tva_valoare, incasare_cu_tva, alte_comentarii)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $ins->bind_param(
                "issssssssdddddidds",
                $bursa_id,
                $data_incarcare,
                $loc_incarcare,
                $data_descarcare,
                $loc_descarcare,
                $comanda_nr,
                $observatii,
                $gol1_de_la,
                $gol1_pana_la,
                $gol1_km,
                $gol1_consum,
                $km,
                $consum,
                $incasare,
                $are_tva_loc,
                $tva_val_loc,
                $inc_cu_tva_loc,
                $alte_comentarii
            );
        } else {
            $ins = $conn->prepare("
                INSERT INTO bursa_locatii
                (bursa_id, data_incarcare, loc_incarcare, data_descarcare, loc_descarcare,
                 comanda_nr, observatii,
                 gol1_de_la, gol1_pana_la, gol1_km, gol1_consum,
                 km, consum, alte_comentarii)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $ins->bind_param(
                "issssssssdddds",
                $bursa_id,
                $data_incarcare,
                $loc_incarcare,
                $data_descarcare,
                $loc_descarcare,
                $comanda_nr,
                $observatii,
                $gol1_de_la,
                $gol1_pana_la,
                $gol1_km,
                $gol1_consum,
                $km,
                $consum,
                $alte_comentarii
            );
        }

        $ins->execute();
    }
}
}

$to_delete = array_diff($existing_ids, $posted_ids);
if (!empty($to_delete)) {
    $ids = implode(',', array_map('intval', $to_delete));
    $conn->query("DELETE FROM bursa_locatii WHERE id IN ($ids)");
}

$res = $conn->query("
    SELECT
        MIN(data_incarcare) AS ds,
        MAX(data_descarcare) AS de
    FROM bursa_locatii
    WHERE bursa_id = $bursa_id
");
$row = $res->fetch_assoc();

$data_start = $row['ds'] ? "'".$conn->real_escape_string($row['ds'])."'" : "NULL";
$data_end   = $row['de'] ? "'".$conn->real_escape_string($row['de'])."'" : "NULL";

$conn->query("
    UPDATE bursa
    SET data_start = $data_start,
        data_end = $data_end
    WHERE id = $bursa_id
");

addLog($conn, 'Bursa editată', "ID: $bursa_id");
header("Location: /flotatrans/modules/Bursa/view.php?id=" . $bursa_id);
exit;


