<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');
if (!$isAdmin) die("Acces interzis");

require_once "../../vendor/autoload.php";

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

$id = (int)($_GET['id'] ?? 0);

$b = $conn->query("
    SELECT b.*,
           a.nume AS sofer,
           m.numar_inmatriculare AS camion,
           r.numar_inmatriculare AS remorca
    FROM bursa b
    LEFT JOIN angajati a ON a.id = b.sofer_id
    LEFT JOIN masini m ON m.id = b.camion_id
    LEFT JOIN remorci r ON r.id = b.remorca_id
    WHERE b.id = $id
")->fetch_assoc();

if (!$b) die("Bursa nu există.");

$locatii = $conn->query("SELECT * FROM bursa_locatii WHERE bursa_id = $id ORDER BY id ASC");

$excel = new Spreadsheet();
$sheet = $excel->getActiveSheet();
$sheet->setTitle("Bursa $id");

$header = [
    "NR. CRT", "NUME ȘOFER", "CAP/REMORCĂ", "CURSA", "DATA ÎN.", "ÎNCĂRCARE",
    "DATA DESC.", "DESCĂRCARE", "COMANDA NR.", "OBSERVAȚII",
    "GOL DE LA", "GOL PÂNĂ LA", "GOL KM", "GOL CONSUM",
    "KM TOTAL", "CONSUM TOTAL", "KM", "CONSUM", "ÎNCASARE", "ALTE COMENTARII"
];

$sheet->fromArray($header, null, "A1");
$sheet->getStyle("A1:T1")->applyFromArray([
    "font" => ["bold" => true],
    "alignment" => ["horizontal" => Alignment::HORIZONTAL_CENTER],
    "fill" => ["fillType" => Fill::FILL_SOLID, "color" => ["rgb" => "DDDDDD"]],
    "borders" => ["allBorders" => ["borderStyle" => Border::BORDER_MEDIUM]]
]);

$row = 2;
$i = 1;
$totalIncasare = 0;
while ($l = $locatii->fetch_assoc()) {
    $km_total = (float)$l['km'] + (float)($l['gol1_km'] ?? 0);
    $cons_total = (float)$l['consum'] + (float)($l['gol1_consum'] ?? 0);
    $incasare = (float)($l['incasare'] ?? 0);
    $totalIncasare += $incasare;

    $sheet->fromArray([
        $i++,
        $b['sofer'],
        trim(($b['camion'] ?? '') . ' ' . ($b['remorca'] ?? '')),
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
        $incasare,
        $l['alte_comentarii']
    ], null, "A$row");

    $sheet->getStyle("J$row")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB("FFF200");
    $sheet->getStyle("A$row:T$row")->applyFromArray([
        "borders" => ["allBorders" => ["borderStyle" => Border::BORDER_THIN]]
    ]);
    $row++;
}

$sheet->setCellValue("R$row", 'TOTAL ÎNCASARE');
$sheet->setCellValue("S$row", $totalIncasare);
$sheet->getStyle("R$row:S$row")->applyFromArray([
    "font" => ["bold" => true],
    "borders" => ["allBorders" => ["borderStyle" => Border::BORDER_THIN]]
]);

foreach (range('A','T') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
header("Content-Disposition: attachment; filename=bursa_$id.xlsx");

$writer = new Xlsx($excel);
$writer->save("php://output");
exit;
