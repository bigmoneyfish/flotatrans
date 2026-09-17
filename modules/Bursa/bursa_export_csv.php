<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');
if (!$isAdmin) die("Acces interzis");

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

if (!$b) die("Bursa nu există.");

header("Content-Type: text/csv; charset=UTF-8");
header("Content-Disposition: attachment; filename=bursa_$id.csv");
echo "ï»¿";

$out = fopen("php://output", "w");

fputcsv($out, [
    "NR. CRT", "NUME ȘOFER", "CAP/REMORCĂ", "CURSA", "DATA ÎNC.",
    "ÎNCĂRCARE", "DATA DESC.", "DESCĂRCARE", "COMANDA NR.", "OBSERVAȚII",
    "KM TOTAL", "CONSUM TOTAL", "ÎNCASARE", "ALTE COMENTARII"
]);

$locatii = $conn->query("SELECT * FROM bursa_locatii WHERE bursa_id = $id ORDER BY id ASC");
$i = 1;
$totalIncasare = 0;

while ($l = $locatii->fetch_assoc()) {
    $km_total = (float)$l['km'] + (float)($l['gol1_km'] ?? 0);
    $cons_total = (float)$l['consum'] + (float)($l['gol1_consum'] ?? 0);
    $incasare = (float)($l['incasare'] ?? 0);
    $totalIncasare += $incasare;

    fputcsv($out, [
        $i++,
        $b['sofer_nume'],
        trim(($b['camion_nr'] ?? '') . ' ' . ($b['remorca_nr'] ?? '')),
        $b['tip_cursa'],
        $l['data_incarcare'],
        $l['loc_incarcare'],
        $l['data_descarcare'],
        $l['loc_descarcare'],
        $l['comanda_nr'],
        $l['observatii'],
        number_format($km_total, 1, '.', ''),
        number_format($cons_total, 2, '.', ''),
        number_format($incasare, 2, '.', ''),
        $l['alte_comentarii']
    ]);
}

fputcsv($out, []);
fputcsv($out, ['', '', '', '', '', '', '', '', '', '', '', 'TOTAL ÎNCASARE', number_format($totalIncasare, 2, '.', ''), '']);

fclose($out);
exit;
