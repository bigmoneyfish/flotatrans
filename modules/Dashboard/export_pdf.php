<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/helpers.php";
requireRole("admin");

require __DIR__ . "/lib.php";

$start_date = $_GET['start_date'] ?? '';
$end_date   = $_GET['end_date'] ?? '';

$filter_start = dash_norm_date($start_date, '2000-01-01');
$filter_end   = dash_norm_date($end_date, date('Y-m-d'));
if ($filter_start > $filter_end) [$filter_start, $filter_end] = [$filter_end, $filter_start];

$ids_selectate = $_GET['camioane'] ?? [];
if (!is_array($ids_selectate)) $ids_selectate = [];
$ids_selectate = array_values(array_unique(array_map('intval', $ids_selectate)));

$incExpr = dash_sql_incasare_totala_expr();

$where_camioane_curse = dash_in_clause('c.camion_id', $ids_selectate);
$where_bursa_camioane = dash_in_clause('b.camion_id', $ids_selectate);
$where_doc_masini = $ids_selectate ? dash_in_clause('d.masina_id', $ids_selectate) : '';
$where_ment = $ids_selectate ? (" AND f.masina_id IN (" . implode(',', $ids_selectate) . ")") : '';

// CURSE totals
$sql_curse_tot = "
    SELECT
        COUNT(*) AS nr_curse,
        COALESCE(SUM(IFNULL(c.km,0)),0) AS km_curse,
        COALESCE(SUM(IFNULL(c.cheltuieli_suplimentare,0)),0) AS chelt_suplim,
        COALESCE(SUM(IFNULL(c.consum_litri,0)),0) AS litri_curse,
        COALESCE(SUM(IFNULL(c.consum_litri,0) * IFNULL(c.pret_carburant,0)),0) AS cost_curse,
        COALESCE(SUM($incExpr),0) AS venituri
    FROM curse c
    WHERE c.status='confirmata'
      AND c.data >= '" . $conn->real_escape_string($filter_start) . "'
      AND c.data <= '" . $conn->real_escape_string($filter_end) . "'
      $where_camioane_curse
";
$curseAgg = $conn->query($sql_curse_tot)->fetch_assoc();
$nr_curse = (int)($curseAgg['nr_curse'] ?? 0);
$km_curse = (float)($curseAgg['km_curse'] ?? 0);
$chelt_suplim = (float)($curseAgg['chelt_suplim'] ?? 0);
$litri_curse = (float)($curseAgg['litri_curse'] ?? 0);
$cost_curse = (float)($curseAgg['cost_curse'] ?? 0);
$venituri = (float)($curseAgg['venituri'] ?? 0);

$pret_mediu = ($litri_curse > 0 && $cost_curse > 0) ? ($cost_curse / $litri_curse) : 0.0;

// BURSA totals
$sql_bursa_agg = "
    SELECT
        COUNT(DISTINCT b.id) AS nr_burse,
        COALESCE(SUM(IFNULL(l.km,0) + IFNULL(l.gol1_km,0)),0) AS km_bursa,
        COALESCE(
            SUM(
                (IFNULL(l.consum,0) * IFNULL(l.km,0) + IFNULL(l.gol1_consum,0) * IFNULL(l.gol1_km,0)) / 100
            ),0
        ) AS litri_bursa
    FROM bursa b
    LEFT JOIN bursa_locatii l ON l.bursa_id = b.id
    WHERE b.data_start >= '" . $conn->real_escape_string($filter_start) . "'
      AND b.data_start <= '" . $conn->real_escape_string($filter_end) . "'
      $where_bursa_camioane
";
$bursaAgg = $conn->query($sql_bursa_agg)->fetch_assoc();
$nr_burse = (int)($bursaAgg['nr_burse'] ?? 0);
$km_bursa = (float)($bursaAgg['km_bursa'] ?? 0);
$litri_bursa = (float)($bursaAgg['litri_bursa'] ?? 0);
$cost_bursa = ($pret_mediu > 0 && $litri_bursa > 0) ? ($litri_bursa * $pret_mediu) : 0.0;

// DOCUMENTE amort by tip
$sql_doc = "
    SELECT d.tip, d.valoare, d.data_inceput, d.data_expirare
    FROM documente d
    WHERE d.activ=1
      AND d.data_inceput IS NOT NULL AND d.data_expirare IS NOT NULL
      AND d.data_inceput <= '" . $conn->real_escape_string($filter_end) . "'
      AND d.data_expirare >= '" . $conn->real_escape_string($filter_start) . "'
      $where_doc_masini
";
$docsRes = $conn->query($sql_doc);
$cost_doc_total = 0.0;
$doc_by_tip = [];
if ($docsRes) {
    while ($d = $docsRes->fetch_assoc()) {
        $v = (float)($d['valoare'] ?? 0);
        if ($v <= 0) continue;
        $p = dash_calc_amortizare($d['data_inceput'], $d['data_expirare'], $v, $filter_start, $filter_end);
        $tip = $d['tip'] ?? 'NECUNOSCUT';
        if (!isset($doc_by_tip[$tip])) $doc_by_tip[$tip] = 0.0;
        $doc_by_tip[$tip] += $p;
        $cost_doc_total += $p;
    }
}
arsort($doc_by_tip);

// MENTENANTA amort
$sql_ment = "
    SELECT f.data, f.data_amortizare, f.cost_piese, f.cost_manopera
    FROM mentenanta f
    WHERE 1=1
      $where_ment
      AND (
        (f.data_amortizare IS NULL AND f.data >= '" . $conn->real_escape_string($filter_start) . "' AND f.data <= '" . $conn->real_escape_string($filter_end) . "')
        OR
        (f.data_amortizare IS NOT NULL AND f.data <= '" . $conn->real_escape_string($filter_end) . "' AND f.data_amortizare >= '" . $conn->real_escape_string($filter_start) . "')
      )
";
$res_ment = $conn->query($sql_ment);
$cost_mentenanta = 0.0;
if ($res_ment) {
    while ($m = $res_ment->fetch_assoc()) {
        $cost_total = (float)($m['cost_piese'] ?? 0) + (float)($m['cost_manopera'] ?? 0);
        if ($cost_total <= 0) continue;
        if (!empty($m['data_amortizare'])) {
            $cost_mentenanta += dash_calc_amortizare($m['data'], $m['data_amortizare'], $cost_total, $filter_start, $filter_end);
        } else {
            $cost_mentenanta += $cost_total;
        }
    }
}

// Admin total
$sql_admin = "SELECT COALESCE(SUM(valoare),0) AS total FROM cheltuieli_admin WHERE data_cheltuiala >= '" . $conn->real_escape_string($filter_start) . "' AND data_cheltuiala <= '" . $conn->real_escape_string($filter_end) . "'";
$total_admin = (float)($conn->query($sql_admin)->fetch_assoc()['total'] ?? 0);

// Salarii total
$start_month = dash_month($filter_start);
$end_month = dash_month($filter_end);
$sql_sal = "SELECT COALESCE(SUM(valoare_neta + diurna - deduceri - opriri),0) AS total FROM salarii_soferi WHERE SUBSTRING(luna,1,7) >= '" . $conn->real_escape_string($start_month) . "' AND SUBSTRING(luna,1,7) <= '" . $conn->real_escape_string($end_month) . "'";
$total_salarii = (float)($conn->query($sql_sal)->fetch_assoc()['total'] ?? 0);

// Profit monthly (limit last 12)
$sql_profit_lunar = "
    SELECT DATE_FORMAT(c.data, '%Y-%m') AS luna,
           COALESCE(SUM($incExpr),0) AS venituri_luna,
           COALESCE(SUM(IFNULL(c.cheltuieli_suplimentare,0)),0) AS chelt_suplim_luna
    FROM curse c
    WHERE c.status='confirmata'
      AND c.data >= '" . $conn->real_escape_string($filter_start) . "'
      AND c.data <= '" . $conn->real_escape_string($filter_end) . "'
      $where_camioane_curse
    GROUP BY luna
    ORDER BY luna DESC
    LIMIT 12
";
$profitRows = [];
$res_pl = $conn->query($sql_profit_lunar);
if ($res_pl) while ($r = $res_pl->fetch_assoc()) $profitRows[] = $r;

// Top trucks (limit 10)
$sql_top = "
    SELECT m.numar_inmatriculare AS camion,
           COALESCE(SUM(($incExpr) - IFNULL(c.cheltuieli_suplimentare,0)),0) AS profit_camion
    FROM curse c
    LEFT JOIN masini m ON m.id = c.camion_id
    WHERE c.status='confirmata'
      AND c.data >= '" . $conn->real_escape_string($filter_start) . "'
      AND c.data <= '" . $conn->real_escape_string($filter_end) . "'
      $where_camioane_curse
    GROUP BY c.camion_id, m.numar_inmatriculare
    ORDER BY profit_camion DESC
    LIMIT 10
";
$topRows = [];
$res_top = $conn->query($sql_top);
if ($res_top) while ($r = $res_top->fetch_assoc()) $topRows[] = $r;

$total_chelt_tehnice = $cost_doc_total + $cost_mentenanta + $chelt_suplim;
$profit_tehnic = $venituri - $total_chelt_tehnice;
$profit_final = $venituri - $total_chelt_tehnice - $total_salarii - $total_admin;

$total_km_combined = $km_curse + $km_bursa;
$total_litri = $litri_curse + $litri_bursa;
$total_cost_fuel = $cost_curse + $cost_bursa;
$consum_comb = ($total_km_combined > 0) ? round(($total_litri / $total_km_combined) * 100, 2) : 0.0;
$cost_pe_km = ($total_km_combined > 0) ? round(($total_cost_fuel / $total_km_combined), 3) : 0.0;

// =====================
// PDF generation (simple)
// =====================

$title = "Raport Dashboard Financiar";
$subtitle = "Perioada: $filter_start - $filter_end";
$truckInfo = $ids_selectate ? ("Camioane: " . implode(',', $ids_selectate)) : "Camioane: toate";

$lines = [];
$lines[] = $subtitle;
$lines[] = $truckInfo;
$lines[] = "";
$lines[] = "VENITURI (CURSE): " . number_format($venituri, 2) . " lei";
$lines[] = "  Nr curse: $nr_curse   Km: " . number_format($km_curse, 0) . "";
$lines[] = "";
$lines[] = "BURSA (estimari): Nr burse: $nr_burse   Km: " . number_format($km_bursa, 0) . "   Litri: " . number_format($litri_bursa, 2);
$lines[] = "";
$lines[] = "COSTURI TEHNICE:";
$lines[] = "  Documente (amort): " . number_format($cost_doc_total, 2) . " lei";
$lines[] = "  Mentenanta (amort): " . number_format($cost_mentenanta, 2) . " lei";
$lines[] = "  Chelt. suplim: " . number_format($chelt_suplim, 2) . " lei";
$lines[] = "  Total: " . number_format($total_chelt_tehnice, 2) . " lei";
$lines[] = "";
$lines[] = "Profit tehnic: " . number_format($profit_tehnic, 2) . " lei";
$lines[] = "Salarii: " . number_format($total_salarii, 2) . " lei";
$lines[] = "Admin: " . number_format($total_admin, 2) . " lei";
$lines[] = "Profit final: " . number_format($profit_final, 2) . " lei";
$lines[] = "";
$lines[] = "CARBURANT (curse + estimare bursa):";
$lines[] = "  Total litri: " . number_format($total_litri, 2) . "   Total cost: " . number_format($total_cost_fuel, 2);
$lines[] = "  Consum: " . ($consum_comb > 0 ? $consum_comb . " L/100km" : "-") . "   Cost/km: " . ($cost_pe_km > 0 ? $cost_pe_km . " lei/km" : "-");
$lines[] = "";

if ($doc_by_tip) {
    $lines[] = "Top documente (amortizat)";
    $i = 0;
    foreach ($doc_by_tip as $tip => $val) {
        $i++;
        if ($i > 8) break;
        $lines[] = "  - " . strtoupper((string)$tip) . ": " . number_format($val, 2) . " lei";
    }
    $lines[] = "";
}

if ($profitRows) {
    $lines[] = "Profit lunar (ultimele 12 luni din interval)";
    foreach ($profitRows as $r) {
        $v = (float)($r['venituri_luna'] ?? 0);
        $c = (float)($r['chelt_suplim_luna'] ?? 0);
        $p = $v - $c;
        $lines[] = "  " . $r['luna'] . ": venit " . number_format($v, 0) . " | chelt " . number_format($c, 0) . " | profit " . number_format($p, 0);
    }
    $lines[] = "";
}

if ($topRows) {
    $lines[] = "Top camioane (profit)";
    foreach ($topRows as $r) {
        $lines[] = "  " . ($r['camion'] ?? 'N/A') . ": " . number_format((float)($r['profit_camion'] ?? 0), 0) . " lei";
    }
}

// Limit to ~45 lines to fit one page
$lines = array_slice($lines, 0, 46);

// Build PDF content stream
$fontTitle = 16;
$fontBody = 11;
$x = 50;
$y = 800;
$lineStep = 14;

$content = "BT\n";
$content .= "/F1 $fontTitle Tf $x $y Td (" . dash_pdf_escape($title) . ") Tj\n";
$content .= "/F1 $fontBody Tf\n";
$content .= "0 -" . (int)($lineStep * 1.8) . " Td (" . dash_pdf_escape($subtitle) . ") Tj\n";
$content .= "0 -$lineStep Td (" . dash_pdf_escape($truckInfo) . ") Tj\n";
$content .= "0 -" . (int)($lineStep * 1.2) . " Td ( ) Tj\n";

foreach ($lines as $ln) {
    if ($ln === $subtitle || $ln === $truckInfo) continue; // already added
    $content .= "0 -$lineStep Td (" . dash_pdf_escape($ln) . ") Tj\n";
}

$content .= "ET\n";

$len = strlen($content);

// Build PDF objects
$obj1 = "1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n";
$obj2 = "2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n";
$obj3 = "3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources<< /Font<< /F1<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> >> >> >>endobj\n";
$obj4 = "4 0 obj<< /Length $len >>stream\n" . $content . "endstream\nendobj\n";

$pdf = "%PDF-1.4\n";
$offsets = [0];

$offsets[1] = strlen($pdf);
$pdf .= $obj1;

$offsets[2] = strlen($pdf);
$pdf .= $obj2;

$offsets[3] = strlen($pdf);
$pdf .= $obj3;

$offsets[4] = strlen($pdf);
$pdf .= $obj4;

// xref
$xrefPos = strlen($pdf);
$pdf .= "xref\n0 5\n";
$pdf .= "0000000000 65535 f \n";
for ($i = 1; $i <= 4; $i++) {
    $pdf .= str_pad((string)$offsets[$i], 10, '0', STR_PAD_LEFT) . " 00000 n \n";
}
$pdf .= "trailer<< /Size 5 /Root 1 0 R >>\n";
$pdf .= "startxref\n" . $xrefPos . "\n%%EOF";

header("Content-Type: application/pdf");
header("Content-Disposition: attachment; filename=dashboard_financiar_{$filter_start}_{$filter_end}.pdf");
header("Content-Length: " . strlen($pdf));

echo $pdf;
