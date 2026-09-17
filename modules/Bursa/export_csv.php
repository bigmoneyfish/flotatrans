<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');
$id = (int)($_GET['id'] ?? 0);

$b = $conn->query("
    SELECT b.*,
           a.nume AS sofer_nume,
           m.numar_inmatriculare AS camion_nr,
           r.numar_inmatriculare AS remorca_nr
    FROM bursa b
    LEFT JOIN angajati a ON a.id = b.sofer_id
    LEFT JOIN masini m ON m.id = b.camion_id
    LEFT JOIN remorci r ON r.id = b.remorca_id
    WHERE b.id = $id
")->fetch_assoc();

if (!$b) {
    die("Bursa nu există.");
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename=bursa_'.$id.'.csv');
echo "ï»¿";

$out = fopen('php://output', 'w');
fputcsv($out, []);

$header = ['NR. CRT', 'NUME ȘOFER', 'CAP/REMORCĂ', 'CURSA', 'DATA', 'ÎNCĂRCARE', 'DATA', 'DESCĂRCARE', 'COMANDA NR.', 'OBSERVAȚII', 'GOL DE LA', 'GOL PÂNĂ LA', 'GOL KM', 'GOL CONSUM', 'KM TOTAL', 'CONSUM TOTAL', 'KM', 'CONSUM'];
if ($isAdmin) {
    $header[] = 'ÎNCASARE';
}
$header[] = 'ALTE COMENTARII';
fputcsv($out, $header);

$general = [
    '',
    $b['sofer_nume'],
    $b['camion_nr'] . ($b['remorca_nr'] ? ' / '. $b['remorca_nr'] : ''),
    $b['tip_cursa'],
    $b['data_start'],
    '',
    $b['data_end'],
    '',
    '',
    '',
    '',
    '',
    '',
    '',
    '',
    '',
    '',
    ''
];
if ($isAdmin) {
    $general[] = '';
}
$general[] = '';
fputcsv($out, $general);

fputcsv($out, []);

$locatii = $conn->query("SELECT * FROM bursa_locatii WHERE bursa_id = $id ORDER BY id ASC");
$i = 1;

while ($l = $locatii->fetch_assoc()) {
    $km_total = (float)$l['km'] + (float)($l['gol1_km'] ?? 0);
    $cons_total = (float)$l['consum'] + (float)($l['gol1_consum'] ?? 0);
    $line = [
        $i++,
        $b['sofer_nume'],
        $b['camion_nr'] . ($b['remorca_nr'] ? ' / '. $b['remorca_nr'] : ''),
        $b['tip_cursa'],
        $l['data_incarcare'],
        $l['loc_incarcare'],
        $l['data_descarcare'],
        $l['loc_descarcare'],
        $l['comanda_nr'],
        $l['observatii'],
        $l['gol1_de_la'] ?? '',
        $l['gol1_pana_la'] ?? '',
        $l['gol1_km'] ?? 0,
        $l['gol1_consum'] ?? 0,
        $km_total,
        $cons_total,
        $l['km'],
        $l['consum'],
    ];
    if ($isAdmin) {
        $line[] = number_format((float)($l['incasare'] ?? 0), 2, '.', '');
    }
    $line[] = $l['alte_comentarii'];
    fputcsv($out, $line);
}

fclose($out);
exit;
