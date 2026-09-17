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

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

$sofer_id = (int)($_POST['sofer_id'] ?? 0);
$camion_id = (int)($_POST['camion_id'] ?? 0);
$remorca_id = !empty($_POST['remorca_id']) ? (int)$_POST['remorca_id'] : 'NULL';
$tip_cursa = $conn->real_escape_string($_POST['tip_cursa'] ?? 'TUR');
$observatii_generale = $conn->real_escape_string($_POST['observatii_generale'] ?? '');
$facturat = isset($_POST['facturat']) ? 1 : 0;

$locatii = $_POST['locatii'] ?? [];

$data_start = null;
$data_end = null;

foreach ($locatii as $loc) {
    if (!empty($loc['data_incarcare'])) {
        if ($data_start === null || $loc['data_incarcare'] < $data_start) {
            $data_start = $loc['data_incarcare'];
        }
    }
    if (!empty($loc['data_descarcare'])) {
        if ($data_end === null || $loc['data_descarcare'] > $data_end) {
            $data_end = $loc['data_descarcare'];
        }
    }
}

$data_start_sql = $data_start ? "'".$conn->real_escape_string($data_start)."'" : "NULL";
$data_end_sql   = $data_end ? "'".$conn->real_escape_string($data_end)."'"   : "NULL";

if ($id > 0) {
    $sql = "
        UPDATE bursa SET
            sofer_id = $sofer_id,
            camion_id = $camion_id,
            remorca_id = $remorca_id,
            tip_cursa = '$tip_cursa',
            data_start = $data_start_sql,
            data_end = $data_end_sql,
            observatii_generale = '$observatii_generale',
            facturat = $facturat
        WHERE id = $id
    ";
    $conn->query($sql);

    $conn->query("DELETE FROM bursa_locatii WHERE bursa_id = $id");
    $bursa_id = $id;
} else {
    $sql = "
        INSERT INTO bursa (
            sofer_id, camion_id, remorca_id, tip_cursa,
            data_start, data_end, observatii_generale,
            confirmat, confirmat_de, confirmat_la, facturat
        )
        VALUES (
            $sofer_id, $camion_id, $remorca_id, '$tip_cursa',
            $data_start_sql, $data_end_sql, '$observatii_generale',
            0, NULL, NULL, $facturat
        )
    ";
    $conn->query($sql);
    $bursa_id = $conn->insert_id;
}

foreach ($locatii as $loc) {
    $raw_inc = normDatetime($loc['data_incarcare'] ?? '');
    $raw_desc = normDatetime($loc['data_descarcare'] ?? '');
    $data_incarcare = $raw_inc ? "'".$conn->real_escape_string($raw_inc)."'" : "NULL";
    $loc_incarcare = $conn->real_escape_string($loc['loc_incarcare'] ?? '');
    $data_descarcare = $raw_desc ? "'".$conn->real_escape_string($raw_desc)."'" : "NULL";
    $loc_descarcare = $conn->real_escape_string($loc['loc_descarcare'] ?? '');
    $comanda_nr = $conn->real_escape_string($loc['comanda_nr'] ?? '');
    $observatii = $conn->real_escape_string($loc['observatii'] ?? '');
    $km = isset($loc['km']) ? (float)$loc['km'] : 0;
    $consum = isset($loc['consum']) ? (float)$loc['consum'] : 0;
    $incasare = ($isAdmin && isset($loc['incasare']) && $loc['incasare'] !== '') ? (float)$loc['incasare'] : 0;
    $are_tva_loc = ($isAdmin && !empty($loc['are_tva'])) ? 1 : 0;
    $tva_procent_loc = $are_tva_loc ? (float)($loc['tva_procent'] ?? 21) : 0.0;
    $tva_val_loc = $are_tva_loc ? round($incasare * $tva_procent_loc / 100, 2) : 0.0;
    $inc_cu_tva_loc = round($incasare + $tva_val_loc, 2);

    $gol1_de_la = $conn->real_escape_string($loc['gol1_de_la'] ?? '');
    $gol1_pana_la = $conn->real_escape_string($loc['gol1_pana_la'] ?? '');
    $gol1_km = isset($loc['gol1_km']) ? (float)$loc['gol1_km'] : 0;
    $gol1_consum = isset($loc['gol1_consum']) ? (float)$loc['gol1_consum'] : 0;
    $alte = $conn->real_escape_string($loc['alte_comentarii'] ?? '');

    if ($loc_incarcare==='' && $loc_descarcare==='' && $km==0 && $consum==0 && $incasare==0 && $gol1_de_la==='' && $gol1_pana_la==='' && $gol1_km==0 && $gol1_consum==0 && $comanda_nr==='' && $observatii==='' && $alte==='') {
        continue;
    }

    // Check if bursa_locatii has TVA columns
static $hasTvaLoc = null;
    if ($hasTvaLoc === null) {
        $r = $conn->query("SHOW COLUMNS FROM bursa_locatii LIKE 'are_tva'");
        $hasTvaLoc = ($r && $r->num_rows > 0);
    }
    if ($hasTvaLoc) {
        $sqlLoc = "INSERT INTO bursa_locatii (bursa_id, data_incarcare, loc_incarcare, data_descarcare, loc_descarcare, comanda_nr, observatii, gol1_de_la, gol1_pana_la, gol1_km, gol1_consum, km, consum, incasare, are_tva, tva_valoare, incasare_cu_tva, alte_comentarii) VALUES ($bursa_id, $data_incarcare, '$loc_incarcare', $data_descarcare, '$loc_descarcare', '$comanda_nr', '$observatii', '$gol1_de_la', '$gol1_pana_la', $gol1_km, $gol1_consum, $km, $consum, $incasare, $are_tva_loc, $tva_val_loc, $inc_cu_tva_loc, '$alte')";
    } else {
        $sqlLoc = "INSERT INTO bursa_locatii (bursa_id, data_incarcare, loc_incarcare, data_descarcare, loc_descarcare, comanda_nr, observatii, gol1_de_la, gol1_pana_la, gol1_km, gol1_consum, km, consum, incasare, alte_comentarii) VALUES ($bursa_id, $data_incarcare, '$loc_incarcare', $data_descarcare, '$loc_descarcare', '$comanda_nr', '$observatii', '$gol1_de_la', '$gol1_pana_la', $gol1_km, $gol1_consum, $km, $consum, $incasare, '$alte')";
    }
    $conn->query($sqlLoc);
}

if ($id > 0) {
    addLog($conn, 'Bursa editată', "ID: $bursa_id");
} else {
    addLog($conn, 'Bursa adăugată', "ID: $bursa_id");
}
header("Location: /flotatrans/modules/Bursa/view.php?id=".$bursa_id);
exit;

