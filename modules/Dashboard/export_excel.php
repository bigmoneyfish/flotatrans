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
$where_fuel_masini = $ids_selectate ? (" AND a.masina_id IN (" . implode(',', $ids_selectate) . ")") : '';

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

// DOCUMENTE amort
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

// Admin lunar
$sql_admin = "
    SELECT DATE_FORMAT(data_cheltuiala, '%Y-%m') AS luna, COALESCE(SUM(valoare),0) AS total_admin
    FROM cheltuieli_admin
    WHERE data_cheltuiala >= '" . $conn->real_escape_string($filter_start) . "'
      AND data_cheltuiala <= '" . $conn->real_escape_string($filter_end) . "'
    GROUP BY luna
    ORDER BY luna ASC
";
$adminRows = [];
$res_admin = $conn->query($sql_admin);
$total_admin = 0.0;
if ($res_admin) {
    while ($r = $res_admin->fetch_assoc()) {
        $adminRows[] = $r;
        $total_admin += (float)$r['total_admin'];
    }
}

// Salarii lunar
$start_month = dash_month($filter_start);
$end_month = dash_month($filter_end);
$sql_sal = "
    SELECT SUBSTRING(luna,1,7) AS luna, COALESCE(SUM(valoare_neta + diurna - deduceri - opriri),0) AS cost_salarial
    FROM salarii_soferi
    WHERE SUBSTRING(luna,1,7) >= '" . $conn->real_escape_string($start_month) . "'
      AND SUBSTRING(luna,1,7) <= '" . $conn->real_escape_string($end_month) . "'
    GROUP BY SUBSTRING(luna,1,7)
    ORDER BY SUBSTRING(luna,1,7) ASC
";
$salRows = [];
$res_sal = $conn->query($sql_sal);
$total_salarii = 0.0;
if ($res_sal) {
    while ($r = $res_sal->fetch_assoc()) {
        $salRows[] = $r;
        $total_salarii += (float)$r['cost_salarial'];
    }
}

// Profit lunar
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
    ORDER BY luna ASC
";
$profitRows = [];
$res_pl = $conn->query($sql_profit_lunar);
if ($res_pl) while ($r = $res_pl->fetch_assoc()) $profitRows[] = $r;

// Top camioane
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

// Fuel / km monthly
$sql_fuel = "
    SELECT DATE_FORMAT(a.data_alimentare, '%Y-%m') AS luna,
           COALESCE(SUM(IFNULL(a.litri,0) * IFNULL(a.pret_litru,0)),0) AS cost_fuel
    FROM alimentari_carburant a
    WHERE a.data_alimentare >= '" . $conn->real_escape_string($filter_start) . "'
      AND a.data_alimentare <= '" . $conn->real_escape_string($filter_end) . "'
      $where_fuel_masini
    GROUP BY luna
    ORDER BY luna ASC
";
$fuelCost = [];
$res_fuel = $conn->query($sql_fuel);
if ($res_fuel) while ($r = $res_fuel->fetch_assoc()) $fuelCost[$r['luna']] = (float)$r['cost_fuel'];

$sql_km = "
    SELECT DATE_FORMAT(c.data, '%Y-%m') AS luna,
           COALESCE(SUM(IFNULL(c.km,0)),0) AS km_luna
    FROM curse c
    WHERE c.status='confirmata'
      AND c.data >= '" . $conn->real_escape_string($filter_start) . "'
      AND c.data <= '" . $conn->real_escape_string($filter_end) . "'
      $where_camioane_curse
    GROUP BY luna
    ORDER BY luna ASC
";
$kmLuna = [];
$res_km = $conn->query($sql_km);
if ($res_km) while ($r = $res_km->fetch_assoc()) $kmLuna[$r['luna']] = (float)$r['km_luna'];

$luni = array_values(array_unique(array_merge(array_keys($fuelCost), array_keys($kmLuna))));
sort($luni);

// Daune + CMR
$sql_daune = "SELECT COALESCE(SUM(valoare),0) AS total FROM daune WHERE data_daunei >= '" . $conn->real_escape_string($filter_start) . "' AND data_daunei <= '" . $conn->real_escape_string($filter_end) . "'";
$total_daune = (float)($conn->query($sql_daune)->fetch_assoc()['total'] ?? 0);
$sql_daune_ang = "SELECT COALESCE(SUM(suma),0) AS total FROM angajati_daune WHERE data >= '" . $conn->real_escape_string($filter_start) . "' AND data <= '" . $conn->real_escape_string($filter_end) . "'";
$total_daune_ang = (float)($conn->query($sql_daune_ang)->fetch_assoc()['total'] ?? 0);
$sql_cmr = "SELECT COALESCE(SUM(valoare),0) AS total FROM documente WHERE activ=1 AND UPPER(tip)='CMR' AND data_inceput >= '" . $conn->real_escape_string($filter_start) . "' AND data_inceput <= '" . $conn->real_escape_string($filter_end) . "'";
$total_cmr = (float)($conn->query($sql_cmr)->fetch_assoc()['total'] ?? 0);

$total_chelt_tehnice = $cost_doc_total + $cost_mentenanta + $chelt_suplim;
$profit_tehnic = $venituri - $total_chelt_tehnice;
$profit_final = $venituri - $total_chelt_tehnice - $total_salarii - $total_admin;

$total_km_combined = $km_curse + $km_bursa;
$total_litri = $litri_curse + $litri_bursa;
$total_cost_fuel = $cost_curse + $cost_bursa;
$cost_pe_km = ($total_km_combined > 0) ? ($total_cost_fuel / $total_km_combined) : 0.0;
$consum_comb = ($total_km_combined > 0) ? (($total_litri / $total_km_combined) * 100) : 0.0;

// ===== OUTPUT TSV (Excel friendly) =====
header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
header("Content-Disposition: attachment; filename=dashboard_financiar_{$filter_start}_{$filter_end}.xls");

function out($line = '') { echo $line . "\n"; }
function tsv_row(array $cols): string {
    $cols = array_map(function($v){
        $v = (string)$v;
        $v = str_replace(["\t", "\r", "\n"], ' ', $v);
        return $v;
    }, $cols);
    return implode("\t", $cols);
}

out(tsv_row(["Dashboard Financiar", "Perioada", $filter_start, $filter_end]));
out(tsv_row(["Camioane selectate", $ids_selectate ? implode(',', $ids_selectate) : 'toate']));
out();

out("REZUMAT");
out(tsv_row(["Venituri (curse)", number_format($venituri,2,'.','')]));
out(tsv_row(["Nr curse", $nr_curse]));
out(tsv_row(["Km curse", number_format($km_curse,0,'.','')]));
out(tsv_row(["Cheltuieli suplimentare (curse)", number_format($chelt_suplim,2,'.','')]));
out();

out("BURSA (estimari)");
out(tsv_row(["Nr burse", $nr_burse]));
out(tsv_row(["Km bursa", number_format($km_bursa,0,'.','')]));
out(tsv_row(["Litri bursa", number_format($litri_bursa,2,'.','')]));
out(tsv_row(["Cost bursa (estimare)", number_format($cost_bursa,2,'.','')]));
out();

out("COSTURI TEHNICE");
out(tsv_row(["Documente amortizate", number_format($cost_doc_total,2,'.','')]));
out(tsv_row(["Mentenanta amortizata", number_format($cost_mentenanta,2,'.','')]));
out(tsv_row(["Cheltuieli suplimentare", number_format($chelt_suplim,2,'.','')]));
out(tsv_row(["Total costuri tehnice", number_format($total_chelt_tehnice,2,'.','')]));
out();

out("SALARII & ADMIN");
out(tsv_row(["Total salarii", number_format($total_salarii,2,'.','')]));
out(tsv_row(["Total cheltuieli administrative", number_format($total_admin,2,'.','')]));
out();

out("PROFIT");
out(tsv_row(["Profit tehnic", number_format($profit_tehnic,2,'.','')]));
out(tsv_row(["Profit final", number_format($profit_final,2,'.','')]));
out();

out("CARBURANT");
out(tsv_row(["Litri curse", number_format($litri_curse,2,'.','')]));
out(tsv_row(["Cost curse", number_format($cost_curse,2,'.','')]));
out(tsv_row(["Pret mediu", number_format($pret_mediu,4,'.','')]));
out(tsv_row(["Total litri (curse+bursa)", number_format($total_litri,2,'.','')]));
out(tsv_row(["Total cost (curse+bursa)", number_format($total_cost_fuel,2,'.','')]));
out(tsv_row(["Cost / km", number_format($cost_pe_km,4,'.','')]));
out(tsv_row(["Consum (curse+bursa)", number_format($consum_comb,2,'.','')]));
out();

out("INFORMATII");
out(tsv_row(["Daune general", number_format($total_daune,2,'.','')]));
out(tsv_row(["Daune angajati", number_format($total_daune_ang,2,'.','')]));
out(tsv_row(["Daune total", number_format($total_daune + $total_daune_ang,2,'.','')]));
out(tsv_row(["CMR (documente)", number_format($total_cmr,2,'.','')]));
out();

out("DOCUMENTE PE TIP (AMORTIZAT)");
out(tsv_row(["Tip", "Suma amortizata"]));
ksort($doc_by_tip);
foreach ($doc_by_tip as $tip => $val) {
    out(tsv_row([$tip, number_format($val,2,'.','')]));
}
out();

out("PROFIT LUNAR");
out(tsv_row(["Luna", "Venituri", "Chelt suplim", "Profit"]));
foreach ($profitRows as $r) {
    $v = (float)($r['venituri_luna'] ?? 0);
    $c = (float)($r['chelt_suplim_luna'] ?? 0);
    out(tsv_row([$r['luna'], number_format($v,2,'.',''), number_format($c,2,'.',''), number_format($v-$c,2,'.','')]));
}
out();

out("TOP CAMIOANE (profit)");
out(tsv_row(["Camion", "Profit"]));
foreach ($topRows as $r) {
    out(tsv_row([$r['camion'] ?? 'N/A', number_format((float)($r['profit_camion'] ?? 0),2,'.','')]));
}
out();

out("CHELTUIELI ADMIN (lunar)");
out(tsv_row(["Luna", "Total"]));
foreach ($adminRows as $r) {
    out(tsv_row([$r['luna'], number_format((float)$r['total_admin'],2,'.','')]));
}
out();

out("SALARII (lunar)");
out(tsv_row(["Luna", "Total"]));
foreach ($salRows as $r) {
    out(tsv_row([$r['luna'], number_format((float)$r['cost_salarial'],2,'.','')]));
}
out();

out("COST CARBURANT / KM (lunar)");
out(tsv_row(["Luna", "Cost fuel", "Km", "Cost/km"]));
foreach ($luni as $luna) {
    $c = $fuelCost[$luna] ?? 0.0;
    $k = $kmLuna[$luna] ?? 0.0;
    $ckm = ($k > 0) ? ($c / $k) : 0.0;
    out(tsv_row([$luna, number_format($c,2,'.',''), number_format($k,0,'.',''), number_format($ckm,4,'.','')]));
}
