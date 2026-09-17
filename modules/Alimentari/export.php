<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

/*
 * Export Alimentari (XLS / CSV)
 * Parametri GET:
 *   tip    = carb | adblue | frig
 *   format = xls | csv
 *   scope  = curent (filtrele active din lista, citite din sesiune)
 *          | luni   (lunile selectate, luni[] = ['2026-05', ...])
 *          | tot    (toate inregistrarile)
 */

$tip    = $_GET['tip']    ?? 'carb';
$format = $_GET['format'] ?? 'xls';
$scope  = $_GET['scope']  ?? 'curent';

if (!in_array($tip, ['carb', 'adblue', 'frig']))  die("Tip invalid.");
if (!in_array($format, ['xls', 'csv']))           die("Format invalid.");
if (!in_array($scope, ['curent', 'luni', 'tot'])) die("Scope invalid.");

$luni = $_GET['luni'] ?? [];
if (!is_array($luni)) $luni = [$luni];
$luni = array_values(array_filter($luni, function ($l) {
    return preg_match('/^\d{4}-\d{2}$/', $l);
}));
if ($scope === 'luni' && !$luni) die("Selecteaza cel putin o luna.");

/* ── Conditii WHERE dupa scope ── */
function whereLuni(string $col, array $luni): string {
    $parts = array_map(function ($l) use ($col) {
        return "DATE_FORMAT($col,'%Y-%m') = '$l'";
    }, $luni);
    return "(" . implode(" OR ", $parts) . ")";
}

$w = [];

if ($tip === 'carb') {
    $dateCol = 'a.data_alimentare';
    if ($scope === 'curent') {
        $f = $_SESSION['alim_carb'] ?? [];
        if (($f['carb_masina'] ?? 'all') !== 'all') $w[] = "a.masina_id = " . (int)$f['carb_masina'];
        if (!empty($f['carb_data_s'])) $w[] = "$dateCol >= '" . $conn->real_escape_string($f['carb_data_s']) . "'";
        if (!empty($f['carb_data_e'])) $w[] = "$dateCol <= '" . $conn->real_escape_string($f['carb_data_e']) . "'";
    } elseif ($scope === 'luni') {
        $w[] = whereLuni($dateCol, $luni);
    }
    $where = $w ? "WHERE " . implode(" AND ", $w) : "";
    $rs = $conn->query("
        SELECT a.*, m.numar_inmatriculare
        FROM alimentari_carburant a
        LEFT JOIN masini m ON m.id = a.masina_id
        $where
        ORDER BY a.data_alimentare ASC, a.id ASC
    ");
    $titlu  = "Alimentari Carburant";
    $header = ['Data', 'Masina', 'Litri', 'Pret/L', 'Valuta', 'Fara TVA', 'TVA', 'Total', 'Total RON', 'Km bord'];

} elseif ($tip === 'adblue') {
    $dateCol = 'a.data_alimentare';
    if ($scope === 'curent') {
        $f = $_SESSION['alim_adb'] ?? [];
        if (($f['adb_masina'] ?? 'all') !== 'all') $w[] = "a.masina_id = " . (int)$f['adb_masina'];
        if (!empty($f['adb_data_s'])) $w[] = "$dateCol >= '" . $conn->real_escape_string($f['adb_data_s']) . "'";
        if (!empty($f['adb_data_e'])) $w[] = "$dateCol <= '" . $conn->real_escape_string($f['adb_data_e']) . "'";
    } elseif ($scope === 'luni') {
        $w[] = whereLuni($dateCol, $luni);
    }
    $where = $w ? "WHERE " . implode(" AND ", $w) : "";
    $rs = $conn->query("
        SELECT a.*, m.numar_inmatriculare,
               CASE WHEN c.id IS NULL THEN 'PECO' ELSE 'STOC' END AS sursa
        FROM alimentari_adblue a
        LEFT JOIN masini m ON m.id = a.masina_id
        LEFT JOIN adblue_consum c ON c.alimentare_id = a.id
        $where
        ORDER BY a.data_alimentare ASC, a.id ASC
    ");
    $titlu  = "Alimentari AdBlue";
    $header = ['Data', 'Masina', 'Sursa', 'Litri', 'Pret/L', 'Valuta', 'Fara TVA', 'TVA', 'Total', 'Total RON', 'Km bord'];

} else { // frig
    $dateCol = 'ar.data_alimentare';
    if ($scope === 'curent') {
        $f = $_SESSION['alim_frig'] ?? [];
        if (($f['frig_remorca'] ?? 'all') !== 'all') $w[] = "ar.remorca_id = " . (int)$f['frig_remorca'];
        if (!empty($f['frig_data_s'])) $w[] = "$dateCol >= '" . $conn->real_escape_string($f['frig_data_s']) . "'";
        if (!empty($f['frig_data_e'])) $w[] = "$dateCol <= '" . $conn->real_escape_string($f['frig_data_e']) . "'";
    } elseif ($scope === 'luni') {
        $w[] = whereLuni($dateCol, $luni);
    }
    $where = $w ? "WHERE " . implode(" AND ", $w) : "";
    $rs = $conn->query("
        SELECT ar.*, r.numar_inmatriculare
        FROM alimentari_remorci ar
        JOIN remorci r ON r.id = ar.remorca_id
        $where
        ORDER BY ar.data_alimentare ASC, ar.id ASC
    ");
    $titlu  = "Alimentari Frig";
    $header = ['Data', 'Remorca', 'Litri', 'Pret/L', 'Valuta', 'Fara TVA', 'TVA', 'Total', 'Total RON', 'Ore TK'];
}

if (!$rs) die("Eroare interogare: " . $conn->error);

/* ── Randuri (aceleasi calcule ca in lista) ── */
$rows = [];
$sum_litri = 0.0; $sum_total_ron = 0.0;

while ($r = $rs->fetch_assoc()) {
    $vlt   = $r['valuta'] ?? 'RON';
    $litri = (float)($tip === 'frig' ? $r['cantitate'] : $r['litri']);
    $pret  = (float)($tip === 'frig' ? $r['pret'] : $r['pret_litru']);

    if (!empty($r['are_tva'])) {
        $total    = (float)$r['total_cu_tva'];
        $tva      = (float)$r['tva_valoare'];
        $fara_tva = $total - $tva;
    } else {
        $total    = $litri * $pret;
        $tva      = 0.0;
        $fara_tva = $total;
    }
    $total_ron = ($vlt !== 'RON') ? (float)($r['total_ron'] ?? 0) : $total;

    $sum_litri     += $litri;
    $sum_total_ron += $total_ron;

    $row = [
        $r['data_alimentare'],
        $r['numar_inmatriculare'] ?: ('card rezerva: ' . ($r['masina_neidentificata'] ?? '?')),
    ];
    if ($tip === 'adblue') $row[] = $r['sursa'] ?? '';
    $row = array_merge($row, [
        number_format($litri, 2, '.', ''),
        number_format($pret, 3, '.', ''),
        $vlt,
        number_format($fara_tva, 2, '.', ''),
        $tva > 0 ? number_format($tva, 2, '.', '') : '',
        number_format($total, 2, '.', ''),
        number_format($total_ron, 2, '.', ''),
        $tip === 'frig'
            ? ($r['ore_tk'] !== null ? number_format((float)$r['ore_tk'], 2, '.', '') : '')
            : ($r['km_bord'] !== null ? (string)(int)$r['km_bord'] : ''),
    ]);
    $rows[] = $row;
}

/* Rand de total */
$totalRow = array_fill(0, count($header), '');
$totalRow[0] = 'TOTAL';
$litriIdx = ($tip === 'adblue') ? 3 : 2;
$ronIdx   = count($header) - 2;
$totalRow[$litriIdx] = number_format($sum_litri, 2, '.', '');
$totalRow[$ronIdx]   = number_format($sum_total_ron, 2, '.', '');

$scopeLabel = $scope === 'tot' ? 'toate'
            : ($scope === 'luni' ? implode('_', $luni) : 'filtre-curente');
$fname = strtolower(str_replace(' ', '_', $titlu)) . "_" . $scopeLabel . "_" . date('Y-m-d');

/* ── Output ── */
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header("Content-Disposition: attachment; filename=\"$fname.csv\"");
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM pentru diacritice in Excel
    fputcsv($out, $header, ';');
    foreach ($rows as $row) fputcsv($out, $row, ';');
    fputcsv($out, $totalRow, ';');
    fclose($out);
    exit();
}

/* XLS: tabel HTML cu content-type Excel (deschis nativ de Excel, pastreaza diacriticele) */
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header("Content-Disposition: attachment; filename=\"$fname.xls\"");
echo "\xEF\xBB\xBF";
echo "<html><head><meta charset='UTF-8'></head><body>";
echo "<table border='1'>";
echo "<tr><th colspan='" . count($header) . "' style='background:#1f2937;color:#fff;font-size:14px'>"
   . htmlspecialchars($titlu) . " — " . htmlspecialchars($scopeLabel) . " — export " . date('Y-m-d') . "</th></tr>";
echo "<tr>";
foreach ($header as $h) echo "<th style='background:#e5e7eb'>" . htmlspecialchars($h) . "</th>";
echo "</tr>";
foreach ($rows as $row) {
    echo "<tr>";
    foreach ($row as $i => $cell) {
        // Data si identificatorii ca text, restul numeric
        $isText = ($i <= ($tip === 'adblue' ? 2 : 1)) || $header[$i] === 'Valuta';
        echo $isText
            ? "<td style='mso-number-format:\"\\@\"'>" . htmlspecialchars((string)$cell) . "</td>"
            : "<td>" . htmlspecialchars((string)$cell) . "</td>";
    }
    echo "</tr>";
}
echo "<tr>";
foreach ($totalRow as $cell) echo "<td style='background:#fef3c7;font-weight:bold'>" . htmlspecialchars((string)$cell) . "</td>";
echo "</tr>";
echo "</table></body></html>";
exit();
