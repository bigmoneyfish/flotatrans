<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");
require __DIR__ . "/lib.php";

header('Content-Type: application/json');

$start = $_GET['start'] ?? date('Y-m-01');
$end   = $_GET['end']   ?? date('Y-m-d');
$start = dash_norm_date($start, date('Y-m-01'));
$end   = dash_norm_date($end,   date('Y-m-d'));
if ($start > $end) [$start, $end] = [$end, $start];

$ids = $_GET['camioane'] ?? [];
if (!is_array($ids)) $ids = [];
$ids = array_values(array_unique(array_map('intval', $ids)));

$show_fara_tva = isset($_GET['fara_tva']) && $_GET['fara_tva'] == '1';

$es  = $conn->real_escape_string($start);
$ee  = $conn->real_escape_string($end);
$sm  = dash_month($start);
$em  = dash_month($end);

$wh_curse  = dash_in_clause('c.camion_id', $ids);
$wh_alim   = dash_in_clause('a.masina_id', $ids);
$wh_bursa  = dash_in_clause('b.camion_id', $ids);
$wh_ment   = $ids ? " AND f.masina_id IN (" . implode(',', $ids) . ")" : '';
$wh_doc    = $ids ? dash_in_clause('d.masina_id', $ids) : '';
$wh_masini = dash_in_clause('masina_id', $ids, ' AND ');

// TVA detection
$_tvaTables = [];
$_r = $conn->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='are_tva'");
if ($_r) while ($_row = $_r->fetch_assoc()) $_tvaTables[$_row['TABLE_NAME']] = true;

$incExpr = dash_sql_incasare_totala_expr();

if (!$show_fara_tva) {
    $incExprTva  = isset($_tvaTables['curse'])
        ? "IF(c.are_tva=1, IFNULL(c.incasare_cu_tva, $incExpr), $incExpr)"
        : $incExpr;
    $sqlBursaTva = isset($_tvaTables['bursa_locatii'])
        ? "IF(l.are_tva=1, IFNULL(l.incasare_cu_tva, IFNULL(l.incasare,0)), IFNULL(l.incasare,0))"
        : "IFNULL(l.incasare,0)";
    $sqlCarbTva  = isset($_tvaTables['alimentari_carburant'])
        ? "IF(a.are_tva=1, IFNULL(a.total_cu_tva, a.litri*a.pret_litru), a.litri*a.pret_litru)"
        : "a.litri*a.pret_litru";
    $sqlAdblue   = isset($_tvaTables['alimentari_adblue'])
        ? "IF(are_tva=1, IFNULL(total_cu_tva, litri*pret_litru), litri*pret_litru)"
        : "litri*pret_litru";
    $sqlFrig     = isset($_tvaTables['alimentari_remorci'])
        ? "IF(are_tva=1, IFNULL(total_cu_tva, cantitate*pret), cantitate*pret)"
        : "cantitate*pret";
    $sqlAdminTva = isset($_tvaTables['cheltuieli_admin'])
        ? "IF(are_tva=1, IFNULL(valoare_cu_tva, valoare), valoare)"
        : "valoare";
    $sqlDauneTva = isset($_tvaTables['angajati_daune'])
        ? "IF(are_tva=1, IFNULL(suma_cu_tva, suma), suma)"
        : "suma";
} else {
    // ─── FARA TVA — baza neta (total_cu_tva - tva_valoare cand exista TVA, altfel baza directa) ───
    $incExprTva  = $incExpr;
    $sqlBursaTva = "IFNULL(l.incasare,0)";
    $sqlCarbTva  = isset($_tvaTables['alimentari_carburant'])
        ? "IF(a.are_tva=1, (IFNULL(a.total_cu_tva,0)-IFNULL(a.tva_valoare,0)), a.litri*a.pret_litru)"
        : "a.litri*a.pret_litru";
    $sqlAdblue   = isset($_tvaTables['alimentari_adblue'])
        ? "IF(are_tva=1, (IFNULL(total_cu_tva,0)-IFNULL(tva_valoare,0)), litri*pret_litru)"
        : "litri*pret_litru";
    $sqlFrig     = isset($_tvaTables['alimentari_remorci'])
        ? "IF(are_tva=1, (IFNULL(total_cu_tva,0)-IFNULL(tva_valoare,0)), cantitate*pret)"
        : "cantitate*pret";
    $sqlAdminTva = "valoare";
    $sqlDauneTva = "suma";
}

$detalii = [];

// 1. CURSE
$r = $conn->query("
    SELECT COALESCE(SUM(c.km),0) AS km,
           COALESCE(SUM(c.cheltuieli_suplimentare),0) AS ch_supl,
           COALESCE(SUM($incExprTva),0) AS venituri
    FROM curse c
    WHERE c.data BETWEEN '$es' AND '$ee' AND ($incExpr) > 0 $wh_curse
")->fetch_assoc();
$venituri   = (float)($r['venituri'] ?? 0);
$km_curse   = (float)($r['km'] ?? 0);
$chelt_supl = (float)($r['ch_supl'] ?? 0);

$det = $conn->query("
    SELECT c.data, c.client, COALESCE(m.numar_inmatriculare,'—') AS camion,
           c.loc_incarcare, c.loc_descarcare,
           ROUND($incExprTva, 2) AS venituri
    FROM curse c LEFT JOIN masini m ON m.id=c.camion_id
    WHERE c.data BETWEEN '$es' AND '$ee' AND ($incExpr) > 0 $wh_curse
    ORDER BY c.data DESC LIMIT 500
");
if ($det) while ($row = $det->fetch_assoc()) $detalii['curse'][] = $row;

// 2. BURSA
$rb = $conn->query("
    SELECT COALESCE(SUM(IFNULL(l.km,0)+IFNULL(l.gol1_km,0)),0) AS km,
           COALESCE(SUM($sqlBursaTva),0) AS incasare
    FROM bursa b LEFT JOIN bursa_locatii l ON l.bursa_id=b.id
    WHERE b.data_start BETWEEN '$es' AND '$ee' $wh_bursa
")->fetch_assoc();
$incasare_bursa = (float)($rb['incasare'] ?? 0);
$km_bursa       = (float)($rb['km'] ?? 0);

$det = $conn->query("
    SELECT b.data_start AS data, l.loc_incarcare, l.loc_descarcare,
           COALESCE(m.numar_inmatriculare,'—') AS camion,
           ROUND($sqlBursaTva, 2) AS incasare
    FROM bursa b
    LEFT JOIN bursa_locatii l ON l.bursa_id=b.id
    LEFT JOIN masini m ON m.id=b.camion_id
    WHERE b.data_start BETWEEN '$es' AND '$ee' AND ($sqlBursaTva) > 0 $wh_bursa
    ORDER BY b.data_start DESC LIMIT 500
");
if ($det) while ($row = $det->fetch_assoc()) $detalii['bursa'][] = $row;

// 3. CARBURANT
$ra = $conn->query("
    SELECT COALESCE(SUM($sqlCarbTva),0) AS cost_al
    FROM alimentari_carburant a
    WHERE a.data_alimentare BETWEEN '$es' AND '$ee' $wh_alim
")->fetch_assoc();
$cost_alimentari = (float)($ra['cost_al'] ?? 0);

$det = $conn->query("
    SELECT a.data_alimentare AS data, COALESCE(m.numar_inmatriculare,'—') AS masina,
           a.litri, a.pret_litru, ROUND($sqlCarbTva, 2) AS total
    FROM alimentari_carburant a LEFT JOIN masini m ON m.id=a.masina_id
    WHERE a.data_alimentare BETWEEN '$es' AND '$ee' $wh_alim
    ORDER BY a.data_alimentare DESC LIMIT 500
");
if ($det) while ($row = $det->fetch_assoc()) $detalii['combustibil'][] = $row;

// 4. ADBLUE
$rblue = $conn->query("
    SELECT COALESCE(SUM($sqlAdblue),0) AS cost_ab
    FROM alimentari_adblue WHERE data_alimentare BETWEEN '$es' AND '$ee' $wh_masini
")->fetch_assoc();
$cost_adblue = (float)($rblue['cost_ab'] ?? 0);

$det = $conn->query("
    SELECT a.data_alimentare AS data, COALESCE(m.numar_inmatriculare,'—') AS masina,
           a.litri, a.pret_litru, ROUND($sqlAdblue, 2) AS total
    FROM alimentari_adblue a LEFT JOIN masini m ON m.id=a.masina_id
    WHERE a.data_alimentare BETWEEN '$es' AND '$ee' $wh_masini
    ORDER BY a.data_alimentare DESC LIMIT 200
");
if ($det) while ($row = $det->fetch_assoc()) $detalii['adblue'][] = $row;

// 5. FRIG
$rfrig = $conn->query("
    SELECT COALESCE(SUM($sqlFrig),0) AS c
    FROM alimentari_remorci WHERE data_alimentare BETWEEN '$es' AND '$ee'
")->fetch_assoc();
$cost_frig = (float)($rfrig['c'] ?? 0);

$det = $conn->query("
    SELECT ar.data_alimentare AS data, COALESCE(r.numar_inmatriculare,'—') AS remorca,
           ar.cantitate, ar.pret, ROUND($sqlFrig, 2) AS total
    FROM alimentari_remorci ar LEFT JOIN remorci r ON r.id=ar.remorca_id
    WHERE ar.data_alimentare BETWEEN '$es' AND '$ee'
    ORDER BY ar.data_alimentare DESC LIMIT 200
");
if ($det) while ($row = $det->fetch_assoc()) $detalii['frig'][] = $row;

// 6. MENTENANTA
$cost_mentenanta = 0.0;
$_mentTvaSelect = isset($_tvaTables['mentenanta']) ? ', f.are_tva, f.total_cu_tva' : '';
$mr = $conn->query("
    SELECT f.id, f.data, f.data_amortizare, f.cost_piese, f.cost_manopera,
           f.descriere, COALESCE(m.numar_inmatriculare,'—') AS masina$_mentTvaSelect
    FROM mentenanta f LEFT JOIN masini m ON m.id=f.masina_id
    WHERE 1=1 $wh_ment
      AND ((f.data_amortizare IS NULL AND f.data BETWEEN '$es' AND '$ee')
        OR (f.data_amortizare IS NOT NULL AND f.data <= '$ee' AND f.data_amortizare >= '$es'))
    ORDER BY f.data DESC LIMIT 300
");
if ($mr) while ($m2 = $mr->fetch_assoc()) {
    $ct = (float)($m2['cost_piese']??0) + (float)($m2['cost_manopera']??0);
    if (!$show_fara_tva && !empty($m2['are_tva']) && !empty($m2['total_cu_tva'])) $ct = (float)$m2['total_cu_tva'];
    if ($ct <= 0) continue;
    $partial = !empty($m2['data_amortizare'])
        ? dash_calc_amortizare($m2['data'], $m2['data_amortizare'], $ct, $start, $end)
        : $ct;
    $cost_mentenanta += $partial;
    $detalii['mentenanta'][] = [
        'data'       => $m2['data'],
        'masina'     => $m2['masina'],
        'descriere'  => mb_substr($m2['descriere'] ?? '', 0, 60),
        'cost_total' => round($ct, 2),
        'amortizat'  => round($partial, 2),
        'amortizare' => $m2['data_amortizare'] ? $m2['data'] . ' → ' . $m2['data_amortizare'] : null,
    ];
}

// 7. DOCUMENTE
$cost_doc_total = 0.0;
$_docTvaSelect = isset($_tvaTables['documente']) ? ', d.are_tva, d.valoare_cu_tva' : '';
$dr = $conn->query("
    SELECT d.id, d.tip, d.valoare, d.data_inceput, d.data_expirare,
           COALESCE(m.numar_inmatriculare, r.numar_inmatriculare, '—') AS vehicul
           $_docTvaSelect
    FROM documente d
    LEFT JOIN masini  m ON m.id=d.masina_id
    LEFT JOIN remorci r ON r.id=d.remorca_id
    WHERE d.activ=1 AND d.valoare > 0
      AND d.data_expirare IS NOT NULL
      AND (d.data_inceput IS NULL OR d.data_inceput <= '$ee')
      AND d.data_expirare >= '$es'
      $wh_doc
    ORDER BY d.tip, d.data_inceput DESC LIMIT 300
");
if ($dr) while ($d2 = $dr->fetch_assoc()) {
    $valDoc = (!$show_fara_tva && !empty($d2['are_tva'])) ? (float)($d2['valoare_cu_tva'] ?? $d2['valoare']) : (float)$d2['valoare'];

    // Fallback documente vechi fără dată de început: presupunem valabilitate de 1 an
    $docStart = $d2['data_inceput'];
    $estimat = '';
    if (!$docStart) {
        $docStart = date('Y-m-d', strtotime($d2['data_expirare'] . ' -1 year +1 day'));
        if ($docStart > $ee) continue;
        $estimat = ' (estimat)';
    }

    $partial = dash_calc_amortizare($docStart, $d2['data_expirare'], $valDoc, $start, $end);
    $cost_doc_total += $partial;
    $detalii['documente'][] = [
        'tip'      => $d2['tip'],
        'vehicul'  => $d2['vehicul'],
        'valoare'  => round($valDoc, 2),
        'perioada' => $docStart . $estimat . ' → ' . $d2['data_expirare'],
        'amortizat'=> round($partial, 2),
    ];
}

// 7b. CMR (asigurare_cmr) — amortizat, inclus la Documente
$wh_cmr = dash_in_clause('ac.masina_id', $ids);
$cr = $conn->query("
    SELECT ac.valoare, ac.data_start, ac.data_end,
           COALESCE(m.numar_inmatriculare,'—') AS vehicul
    FROM asigurare_cmr ac
    LEFT JOIN masini m ON m.id=ac.masina_id
    WHERE ac.valoare > 0
      AND ac.data_start IS NOT NULL AND ac.data_end IS NOT NULL
      AND ac.data_start <= '$ee' AND ac.data_end >= '$es'
      $wh_cmr
    ORDER BY ac.data_start DESC LIMIT 100
");
if ($cr) while ($c2 = $cr->fetch_assoc()) {
    $partial = dash_calc_amortizare($c2['data_start'], $c2['data_end'], (float)$c2['valoare'], $start, $end);
    $cost_doc_total += $partial;
    $detalii['documente'][] = [
        'tip'      => 'cmr',
        'vehicul'  => $c2['vehicul'],
        'valoare'  => round((float)$c2['valoare'], 2),
        'perioada' => $c2['data_start'] . ' → ' . $c2['data_end'],
        'amortizat'=> round($partial, 2),
    ];
}

// 8. SALARII
$total_salarii = 0.0;
$det = $conn->query("
    SELECT SUBSTRING(luna,1,7) AS luna, sofer_id, salariu_brut
    FROM salarii
    WHERE SUBSTRING(luna,1,7) BETWEEN '$sm' AND '$em'
    ORDER BY luna DESC, salariu_brut DESC LIMIT 300
");
if ($det) while ($row = $det->fetch_assoc()) {
    // Prorata pe zile: la perioade parțiale se ia fracția din salariul lunii
    $fr = dash_luna_fractiune($row['luna'], $start, $end);
    $total_salarii += (float)$row['salariu_brut'] * $fr;
    $key = $row['sofer_id'] ?? '';
    $nume = '—';
    if (strpos($key,'SOF-') === 0) {
        $id2 = intval(str_replace('SOF-','',$key));
        $nm = $conn->query("SELECT nume FROM soferi WHERE id=$id2")->fetch_assoc();
        $nume = ($nm['nume'] ?? '—') . ' (șofer)';
    } elseif (strpos($key,'ANG-') === 0) {
        $id2 = intval(str_replace('ANG-','',$key));
        $nm = $conn->query("SELECT nume FROM angajati WHERE id=$id2")->fetch_assoc();
        $nume = ($nm['nume'] ?? '—') . ' (angajat)';
    }
    $detalii['salarii'][] = [
        'luna'    => $row['luna'] . ($fr < 1.0 ? ' (' . round($fr * 100) . '%)' : ''),
        'angajat' => $nume,
        'brut'    => round((float)$row['salariu_brut'] * $fr, 2),
    ];
}

// 9. CHELTUIELI ADMIN
$total_admin = 0.0;
$det = $conn->query("
    SELECT data_cheltuiala AS data, descriere, ROUND($sqlAdminTva, 2) AS valoare
    FROM cheltuieli_admin
    WHERE data_cheltuiala BETWEEN '$es' AND '$ee'
    ORDER BY data_cheltuiala DESC LIMIT 300
");
if ($det) while ($row = $det->fetch_assoc()) {
    $total_admin += (float)$row['valoare'];
    $detalii['admin'][] = ['data' => $row['data'], 'descriere' => mb_substr($row['descriere'] ?? '', 0, 60), 'valoare' => $row['valoare']];
}

// 10. FACTURI
$total_facturi = 0.0;
$sqlFacturiTva = $show_fara_tva ? "total" : "IFNULL(total_cu_tva,total)";
$det = $conn->query("
    SELECT data_factura AS data, nume, ROUND($sqlFacturiTva, 2) AS total
    FROM facturi WHERE data_factura BETWEEN '$es' AND '$ee'
    ORDER BY data_factura DESC LIMIT 300
");
if ($det) while ($row = $det->fetch_assoc()) {
    $total_facturi += (float)$row['total'];
    $detalii['facturi'][] = ['data' => $row['data'], 'nume' => mb_substr($row['nume'] ?? '', 0, 60), 'total' => $row['total']];
}

// 11. DAUNE
$total_daune_veh = (float)$conn->query("SELECT COALESCE(SUM(valoare),0) AS t FROM daune WHERE data_daunei BETWEEN '$es' AND '$ee'")->fetch_assoc()['t'];
$total_daune_ang = (float)$conn->query("SELECT COALESCE(SUM($sqlDauneTva),0) AS t FROM angajati_daune WHERE data BETWEEN '$es' AND '$ee'")->fetch_assoc()['t'];
$daune_total = $total_daune_veh + $total_daune_ang;

$det = $conn->query("SELECT data_daunei AS data, 'vehicul' AS tip, descriere, valoare AS suma FROM daune WHERE data_daunei BETWEEN '$es' AND '$ee' ORDER BY data_daunei DESC LIMIT 100");
if ($det) while ($row = $det->fetch_assoc()) $detalii['daune'][] = ['data'=>$row['data'],'tip'=>$row['tip'],'descriere'=>mb_substr($row['descriere']??'',0,60),'suma'=>round((float)$row['suma'],2)];

$det = $conn->query("SELECT data, 'angajat' AS tip, descriere, suma FROM angajati_daune WHERE data BETWEEN '$es' AND '$ee' ORDER BY data DESC LIMIT 100");
if ($det) while ($row = $det->fetch_assoc()) $detalii['daune'][] = ['data'=>$row['data'],'tip'=>$row['tip'],'descriere'=>mb_substr($row['descriere']??'',0,60),'suma'=>round((float)$row['suma'],2)];

echo json_encode([
    'start'=>$start,'end'=>$end,
    'venituri'=>round($venituri,2),'incasare_bursa'=>round($incasare_bursa,2),
    'cost_alimentari'=>round($cost_alimentari,2),'cost_adblue'=>round($cost_adblue,2),
    'cost_frig'=>round($cost_frig,2),'cost_mentenanta'=>round($cost_mentenanta,2),
    'cost_doc_total'=>round($cost_doc_total,2),'chelt_supl'=>round($chelt_supl,2),
    'total_salarii'=>round($total_salarii,2),'total_admin'=>round($total_admin,2),
    'total_facturi'=>round($total_facturi,2),'daune_total'=>round($daune_total,2),
    'km_total'=>round($km_curse+$km_bursa,1),
    'detalii'=>$detalii,
], JSON_UNESCAPED_UNICODE);