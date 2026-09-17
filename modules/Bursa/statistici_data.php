<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

header('Content-Type: application/json; charset=utf-8');

$data_start = $_POST['data_start'] ?? null;
$data_end   = $_POST['data_end'] ?? null;

$soferi     = $_POST['soferi'] ?? [];
$camioane   = $_POST['camioane'] ?? [];
$tipuri     = $_POST['tipuri'] ?? [];

// bază
$where = " WHERE 1=1 ";

// date
if (!empty($data_start)) {
    $ds = $conn->real_escape_string($data_start);
    $where .= " AND l.data_incarcare >= '$ds' ";
}
if (!empty($data_end)) {
    $de = $conn->real_escape_string($data_end);
    $where .= " AND l.data_incarcare <= '$de' ";
}

// soferi
if (!empty($soferi) && is_array($soferi)) {
    $ids = array_map('intval', $soferi);
    $ids = array_filter($ids, fn($v) => $v > 0);
    if ($ids) {
        $where .= " AND b.sofer_id IN (" . implode(',', $ids) . ") ";
    }
}

// camioane
if (!empty($camioane) && is_array($camioane)) {
    $ids = array_map('intval', $camioane);
    $ids = array_filter($ids, fn($v) => $v > 0);
    if ($ids) {
        $where .= " AND b.camion_id IN (" . implode(',', $ids) . ") ";
    }
}

// tipuri cursă
if (!empty($tipuri) && is_array($tipuri)) {
    $allowed = ['TUR','RETUR','AMBELE'];
    $filtrate = array_values(array_intersect($tipuri, $allowed));
    if ($filtrate) {
        $in = "'" . implode("','", array_map([$conn, 'real_escape_string'], $filtrate)) . "'";
        $where .= " AND b.tip_cursa IN ($in) ";
    }
}

// =============== TOTALURI ===============
$sqlTotals = "
    SELECT 
        COALESCE(SUM(IFNULL(l.km,0) + IFNULL(l.gol1_km,0)),0) AS total_km,
        COALESCE(
            SUM(
                (IFNULL(l.consum,0) * IFNULL(l.km,0) +
                 IFNULL(l.gol1_consum,0) * IFNULL(l.gol1_km,0)) / 100
            ),0
        ) AS total_litri,
        COUNT(*) AS locatii
    FROM bursa_locatii l
    JOIN bursa b ON b.id = l.bursa_id
    $where
";
$totalsRes   = $conn->query($sqlTotals)->fetch_assoc();
$total_km    = (float)$totalsRes['total_km'];
$total_litri = (float)$totalsRes['total_litri'];
$locatii     = (int)$totalsRes['locatii'];

$consum100 = ($total_km > 0 && $total_litri > 0)
    ? ($total_litri * 100 / $total_km)
    : null;

// =============== CHART ZILNIC KM ===============
$sqlKmZile = "
    SELECT 
        l.data_incarcare AS zi,
        SUM(IFNULL(l.km,0) + IFNULL(l.gol1_km,0)) AS km
    FROM bursa_locatii l
    JOIN bursa b ON b.id = l.bursa_id
    $where
    GROUP BY zi
    ORDER BY zi
";
$resKm = $conn->query($sqlKmZile);
$labelsKm = [];
$valuesKm = [];
while ($row = $resKm->fetch_assoc()) {
    $labelsKm[] = $row['zi'];
    $valuesKm[] = (float)$row['km'];
}

// =============== CHART ZILNIC CONSUM ===============
$sqlConsZile = "
    SELECT 
        l.data_incarcare AS zi,
        SUM(IFNULL(l.km,0) + IFNULL(l.gol1_km,0)) AS km,
        SUM(
            (IFNULL(l.consum,0) * IFNULL(l.km,0) +
             IFNULL(l.gol1_consum,0) * IFNULL(l.gol1_km,0)) / 100
        ) AS litri
    FROM bursa_locatii l
    JOIN bursa b ON b.id = l.bursa_id
    $where
    GROUP BY zi
    ORDER BY zi
";
$resCons = $conn->query($sqlConsZile);
$labelsCons = [];
$valuesCons = [];
while ($row = $resCons->fetch_assoc()) {
    $labelsCons[] = $row['zi'];
    $valuesCons[] = ($row['km'] > 0)
        ? ($row['litri'] * 100 / $row['km'])
        : null;
}

// =============== DETALIU ȘOFERI ===============
$sqlDrivers = "
    SELECT 
        b.sofer_id,
        a.nume,
        SUM(IFNULL(l.km,0) + IFNULL(l.gol1_km,0)) AS km,
        SUM(
            (IFNULL(l.consum,0) * IFNULL(l.km,0) +
             IFNULL(l.gol1_consum,0) * IFNULL(l.gol1_km,0)) / 100
        ) AS litri
    FROM bursa_locatii l
    JOIN bursa b ON b.id = l.bursa_id
    LEFT JOIN angajati a ON a.id = b.sofer_id
    $where
    GROUP BY b.sofer_id, a.nume
    ORDER BY a.nume
";
$resDrivers = $conn->query($sqlDrivers);
$drivers = [];
while ($row = $resDrivers->fetch_assoc()) {
    $dKm = (float)$row['km'];
    $dLitri = (float)$row['litri'];

    $drivers[] = [
        'id'        => (int)$row['sofer_id'],
        'nume'      => $row['nume'] ?: 'Nesetat',
        'km'        => $dKm,
        'consum'    => $dLitri,
        'consum100' => ($dKm > 0 && $dLitri > 0) ? ($dLitri * 100 / $dKm) : null
    ];
}

// =============== DETALIU CAMIOANE ===============
$sqlTrucks = "
    SELECT 
        b.camion_id,
        m.numar_inmatriculare AS camion,
        SUM(IFNULL(l.km,0) + IFNULL(l.gol1_km,0)) AS km,
        SUM(
            (IFNULL(l.consum,0) * IFNULL(l.km,0) +
             IFNULL(l.gol1_consum,0) * IFNULL(l.gol1_km,0)) / 100
        ) AS litri
    FROM bursa_locatii l
    JOIN bursa b ON b.id = l.bursa_id
    LEFT JOIN masini m ON m.id = b.camion_id
    $where
    GROUP BY b.camion_id, m.numar_inmatriculare
    ORDER BY m.numar_inmatriculare
";
$resTrucks = $conn->query($sqlTrucks);
$trucks = [];
while ($row = $resTrucks->fetch_assoc()) {
    $tKm = (float)$row['km'];
    $tLitri = (float)$row['litri'];

    $trucks[] = [
        'id'        => (int)$row['camion_id'],
        'camion'    => $row['camion'] ?: 'Nesetat',
        'km'        => $tKm,
        'consum'    => $tLitri,
        'consum100' => ($tKm > 0 && $tLitri > 0) ? ($tLitri * 100 / $tKm) : null
    ];
}

// RĂSPUNS JSON
echo json_encode([
    'totals' => [
        'km'        => $total_km,
        'consum'    => $total_litri,
        'locatii'   => $locatii,
        'consum100' => $consum100
    ],
    'chart_km' => [
        'labels' => $labelsKm,
        'values' => $valuesKm
    ],
    'chart_consum' => [
        'labels' => $labelsCons,
        'values' => $valuesCons
    ],
    'drivers' => $drivers,
    'trucks'  => $trucks
]);
