<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');

$where = " WHERE 1 ";

if (!empty($_GET['sofer_id'])) {
    $sofer_id = (int)$_GET['sofer_id'];
    $where .= " AND b.sofer_id = $sofer_id ";
}

if (!empty($_GET['camion_id'])) {
    $camion_id = (int)$_GET['camion_id'];
    $where .= " AND b.camion_id = $camion_id ";
}

if (!empty($_GET['tip_cursa'])) {
    $tip = $conn->real_escape_string($_GET['tip_cursa']);
    $where .= " AND b.tip_cursa = '$tip' ";
}

if (!empty($_GET['data_start']) && !empty($_GET['data_end'])) {
    $ds = $conn->real_escape_string($_GET['data_start']);
    $de = $conn->real_escape_string($_GET['data_end']);
    $where .= " AND (b.data_start IS NULL OR b.data_start >= '$ds')
                AND (b.data_end IS NULL OR b.data_end <= '$de') ";
}

if (isset($_GET['facturat']) && $_GET['facturat'] !== '') {
    $facturat = (int)$_GET['facturat'];
    $where .= " AND b.facturat = $facturat ";
}

$q = "
SELECT b.*,
       a.nume AS sofer_nume,
       m.numar_inmatriculare AS camion_nr,
       r.numar_inmatriculare AS remorca_nr,

       (SELECT COUNT(*) FROM bursa_locatii bl WHERE bl.bursa_id = b.id) AS total_locatii,
       (SELECT SUM(IFNULL(km,0) + IFNULL(gol1_km,0)) FROM bursa_locatii bl WHERE bl.bursa_id = b.id) AS total_km,
       (SELECT SUM(IFNULL(incasare,0)) FROM bursa_locatii bl WHERE bl.bursa_id = b.id) AS total_incasare,
       (
         SELECT CASE
              WHEN SUM(IFNULL(km,0) + IFNULL(gol1_km,0)) > 0
              THEN SUM((IFNULL(consum,0) * IFNULL(km,0) + IFNULL(gol1_consum,0) * IFNULL(gol1_km,0)) / 100) * 100
                   / SUM(IFNULL(km,0) + IFNULL(gol1_km,0))
              ELSE NULL
            END
         FROM bursa_locatii bl
         WHERE bl.bursa_id = b.id
       ) AS media_consum
FROM bursa b
LEFT JOIN angajati a ON a.id = b.sofer_id
LEFT JOIN masini m ON m.id = b.camion_id
LEFT JOIN remorci r ON r.id = b.remorca_id
$where
ORDER BY b.data_start DESC, b.data_end DESC, b.id DESC
";

$rows = $conn->query($q);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename=bursa_lista_' . date('Y-m-d') . '.csv');
echo "ï»¿";

$out = fopen('php://output', 'w');

$header = [
    'ID', 'Șofer', 'Camion', 'Remorcă', 'Tip cursă', 'Data start', 'Data end',
    'Locații', 'Total KM', 'Consum mediu (L/100km)', 'Facturat'
];
if ($isAdmin) {
    $header[] = 'Total încasare';
    $header[] = 'Confirmat';
}

fputcsv($out, $header);

if ($rows && $rows->num_rows) {
    while ($r = $rows->fetch_assoc()) {
        $line = [
            (int)$r['id'],
            $r['sofer_nume'] ?? '',
            $r['camion_nr'] ?? '',
            $r['remorca_nr'] ?? '',
            $r['tip_cursa'] ?? '',
            $r['data_start'] ?? '',
            $r['data_end'] ?? '',
            (int)($r['total_locatii'] ?? 0),
            $r['total_km'] !== null ? number_format((float)$r['total_km'], 1, '.', '') : '',
            $r['media_consum'] !== null ? number_format((float)$r['media_consum'], 2, '.', '') : '',
            ((int)($r['facturat'] ?? 0)) ? 'DA' : 'NU',
        ];
        if ($isAdmin) {
            $line[] = number_format((float)($r['total_incasare'] ?? 0), 2, '.', '');
            $line[] = ((int)($r['confirmat'] ?? 0)) ? 'DA' : 'NU';
        }
        fputcsv($out, $line);
    }
}

fclose($out);
exit;
