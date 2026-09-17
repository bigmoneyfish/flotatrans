<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/helpers.php";

if (($_SESSION['user']['role'] ?? '') === 'mecanic') {
    header("Location: /flotatrans/Intretinere/list");
    exit();
}
requireRole("admin");
require __DIR__ . "/lib.php";

/* ══════════════════════════════════════════════
   1) FILTRE
══════════════════════════════════════════════ */
$start_date = $_GET['start_date'] ?? '';
$end_date   = $_GET['end_date']   ?? '';

$filter_start = dash_norm_date($start_date, date('Y-m-01'));
$filter_end   = dash_norm_date($end_date,   date('Y-m-d'));
if ($filter_start > $filter_end) [$filter_start, $filter_end] = [$filter_end, $filter_start];

$ids_selectate = $_GET['camioane'] ?? [];
if (!is_array($ids_selectate)) $ids_selectate = [];
$ids_selectate = array_values(array_unique(array_map('intval', $ids_selectate)));

$show_fara_tva = isset($_GET['fara_tva']) && $_GET['fara_tva'] == '1';

$esc_start   = $conn->real_escape_string($filter_start);
$esc_end     = $conn->real_escape_string($filter_end);
$start_month = dash_month($filter_start);
$end_month   = dash_month($filter_end);

$wh_curse  = dash_in_clause('c.camion_id', $ids_selectate);
$wh_alim   = dash_in_clause('a.masina_id', $ids_selectate);
$wh_bursa  = dash_in_clause('b.camion_id', $ids_selectate);
$wh_ment   = $ids_selectate ? " AND f.masina_id IN (" . implode(',', $ids_selectate) . ")" : '';
$wh_doc    = $ids_selectate ? dash_in_clause('d.masina_id', $ids_selectate) : '';
$wh_masini = dash_in_clause('masina_id', $ids_selectate, ' AND ');

$camioane_rs = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");

/* ══════════════════════════════════════════════
   2) CURSE — curse cu incasare completata
      (prinde atât status='confirmata' cât și
       curse cu incasare completată direct)
══════════════════════════════════════════════ */
$incExpr = dash_sql_incasare_totala_expr();

// Detect which tables have TVA columns (graceful degradation if migration not yet run)
$_tvaTables = [];
$_r = $conn->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='are_tva'");
if ($_r) while ($_row = $_r->fetch_assoc()) $_tvaTables[$_row['TABLE_NAME']] = true;

$_docTvaSelect  = isset($_tvaTables['documente'])  ? ', d.are_tva, d.valoare_cu_tva' : '';
$_mentTvaSelect = isset($_tvaTables['mentenanta'])  ? ', f.are_tva, f.total_cu_tva' : '';

if (!$show_fara_tva) {
    // ─── CU TVA (comportament original) ───
    $incExprTva      = isset($_tvaTables['curse'])
        ? "IF(c.are_tva=1, IFNULL(c.incasare_cu_tva, $incExpr), $incExpr)"
        : $incExpr;
    $sqlBursaTva     = isset($_tvaTables['bursa_locatii'])
        ? "IF(l.are_tva=1, IFNULL(l.incasare_cu_tva, IFNULL(l.incasare,0)), IFNULL(l.incasare,0))"
        : "IFNULL(l.incasare,0)";
} else {
    // ─── FARA TVA — baza neta, indiferent de are_tva ───
    $incExprTva  = $incExpr;
    $sqlBursaTva = "IFNULL(l.incasare,0)";
}

// Carburant: folosim total_ron dacă există (EUR/HUF convertit), altfel calculăm din total_cu_tva
$_carbHasRon = $conn->query("SHOW COLUMNS FROM alimentari_carburant LIKE 'total_ron'")->num_rows > 0;
$_carbHasTva = isset($_tvaTables['alimentari_carburant']);
if (!$show_fara_tva) {
    if ($_carbHasRon) {
        $sqlCarbTva = "COALESCE(a.total_ron, IF(a.are_tva=1, IFNULL(a.total_cu_tva, a.litri*a.pret_litru), a.litri*a.pret_litru))";
    } elseif ($_carbHasTva) {
        $sqlCarbTva = "IF(a.are_tva=1, IFNULL(a.total_cu_tva, a.litri*a.pret_litru), a.litri*a.pret_litru)";
    } else {
        $sqlCarbTva = "a.litri*a.pret_litru";
    }
} else {
    // fara TVA = total_cu_tva - tva_valoare (convertit RON daca e cazul), sau baza directa daca nu are TVA
    $_faraExpr = "(IFNULL(a.total_cu_tva,0) - IFNULL(a.tva_valoare,0))";
    if ($_carbHasRon) {
        $sqlCarbTva = "COALESCE(
            IF(a.are_tva=1, $_faraExpr * IFNULL(a.curs_bnr,1), a.total_ron),
            IF(a.are_tva=1, $_faraExpr, a.litri*a.pret_litru)
        )";
    } elseif ($_carbHasTva) {
        $sqlCarbTva = "IF(a.are_tva=1, $_faraExpr, a.litri*a.pret_litru)";
    } else {
        $sqlCarbTva = "a.litri*a.pret_litru";
    }
}
$sqlCarbLitreTva = $sqlCarbTva;

$_adbHasRon = $conn->query("SHOW COLUMNS FROM alimentari_adblue LIKE 'total_ron'")->num_rows > 0;
if (!$show_fara_tva) {
    if ($_adbHasRon) {
        $sqlAdblue = "COALESCE(total_ron, IF(are_tva=1, IFNULL(total_cu_tva, litri*pret_litru), litri*pret_litru))";
    } elseif (isset($_tvaTables['alimentari_adblue'])) {
        $sqlAdblue = "IF(are_tva=1, IFNULL(total_cu_tva, litri*pret_litru), litri*pret_litru)";
    } else {
        $sqlAdblue = "litri*pret_litru";
    }
} else {
    $_faraExpr = "(IFNULL(total_cu_tva,0) - IFNULL(tva_valoare,0))";
    if ($_adbHasRon) {
        $sqlAdblue = "COALESCE(
            IF(are_tva=1, $_faraExpr * IFNULL(curs_bnr,1), total_ron),
            IF(are_tva=1, $_faraExpr, litri*pret_litru)
        )";
    } elseif (isset($_tvaTables['alimentari_adblue'])) {
        $sqlAdblue = "IF(are_tva=1, $_faraExpr, litri*pret_litru)";
    } else {
        $sqlAdblue = "litri*pret_litru";
    }
}

$_frigHasRon = $conn->query("SHOW COLUMNS FROM alimentari_remorci LIKE 'total_ron'")->num_rows > 0;
if (!$show_fara_tva) {
    if ($_frigHasRon) {
        $sqlFrig = "COALESCE(total_ron, IF(are_tva=1, IFNULL(total_cu_tva, cantitate*pret), cantitate*pret))";
    } elseif (isset($_tvaTables['alimentari_remorci'])) {
        $sqlFrig = "IF(are_tva=1, IFNULL(total_cu_tva, cantitate*pret), cantitate*pret)";
    } else {
        $sqlFrig = "cantitate*pret";
    }
} else {
    $_faraExpr = "(IFNULL(total_cu_tva,0) - IFNULL(tva_valoare,0))";
    if ($_frigHasRon) {
        $sqlFrig = "COALESCE(
            IF(are_tva=1, $_faraExpr * IFNULL(curs_bnr,1), total_ron),
            IF(are_tva=1, $_faraExpr, cantitate*pret)
        )";
    } elseif (isset($_tvaTables['alimentari_remorci'])) {
        $sqlFrig = "IF(are_tva=1, $_faraExpr, cantitate*pret)";
    } else {
        $sqlFrig = "cantitate*pret";
    }
}

if (!$show_fara_tva) {
    $sqlAdminTva = isset($_tvaTables['cheltuieli_admin'])
        ? "IF(are_tva=1, IFNULL(valoare_cu_tva, valoare), valoare)"
        : "valoare";
    $sqlDauneTva = isset($_tvaTables['angajati_daune'])
        ? "IF(are_tva=1, IFNULL(suma_cu_tva, suma), suma)"
        : "suma";
} else {
    // fara TVA = baza (valoare/suma), aceeasi indiferent de are_tva
    $sqlAdminTva = "valoare";
    $sqlDauneTva = "suma";
}

// Filtru permisiv: curse cu incasare completată (indiferent de status)
$curse_where = "c.data BETWEEN '$esc_start' AND '$esc_end'
      AND ($incExpr) > 0
      $wh_curse";

$r = $conn->query("
    SELECT COUNT(*) AS nr,
           COALESCE(SUM(c.km),0) AS km,
           COALESCE(SUM(c.cheltuieli_suplimentare),0) AS ch_supl,
           COALESCE(SUM(c.consum_litri),0) AS litri,
           COALESCE(SUM(c.consum_litri * c.pret_carburant),0) AS cost_cb,
           COALESCE(SUM($incExprTva),0) AS venituri
    FROM curse c
    WHERE $curse_where
")->fetch_assoc();

$nr_curse    = (int)  ($r['nr']       ?? 0);
$km_curse    = (float)($r['km']       ?? 0);
$chelt_supl  = (float)($r['ch_supl']  ?? 0);
$litri_curse = (float)($r['litri']    ?? 0);
$cost_curse  = (float)($r['cost_cb']  ?? 0);
$venituri    = (float)($r['venituri'] ?? 0);
$pret_mediu  = ($litri_curse > 0 && $cost_curse > 0) ? $cost_curse / $litri_curse : 0.0;

// Total km (inclusiv fără incasare, pentru consum)
$km_toate = (float)$conn->query("
    SELECT COALESCE(SUM(km),0) AS km FROM curse c
    WHERE c.data BETWEEN '$esc_start' AND '$esc_end' $wh_curse
")->fetch_assoc()['km'];

$curseDet = [];
$cd = $conn->query("
    SELECT c.id, c.data, c.km, c.cheltuieli_suplimentare,
           $incExprTva AS inc_calc, m.numar_inmatriculare AS camion
    FROM curse c LEFT JOIN masini m ON m.id=c.camion_id
    WHERE $curse_where
    ORDER BY c.data DESC, c.id DESC LIMIT 300
");
if ($cd) while ($row = $cd->fetch_assoc()) {
    $row['profit_op'] = (float)$row['inc_calc'] - (float)$row['cheltuieli_suplimentare'];
    $curseDet[] = $row;
}

/* ══════════════════════════════════════════════
   3) BURSĂ — inclusiv incasare per locatie
══════════════════════════════════════════════ */
$rb = $conn->query("
    SELECT COUNT(DISTINCT b.id) AS nr,
           COALESCE(SUM(IFNULL(l.km,0)+IFNULL(l.gol1_km,0)),0) AS km,
           COALESCE(SUM((IFNULL(l.consum,0)*IFNULL(l.km,0)+IFNULL(l.gol1_consum,0)*IFNULL(l.gol1_km,0))/100),0) AS litri,
           COALESCE(SUM($sqlBursaTva),0) AS incasare
    FROM bursa b LEFT JOIN bursa_locatii l ON l.bursa_id=b.id
    WHERE b.data_start BETWEEN '$esc_start' AND '$esc_end' $wh_bursa
")->fetch_assoc();

$nr_burse       = (int)  ($rb['nr']       ?? 0);
$km_bursa       = (float)($rb['km']       ?? 0);
$litri_bursa    = (float)($rb['litri']    ?? 0);
$incasare_bursa = (float)($rb['incasare'] ?? 0);
$cost_bursa     = ($pret_mediu > 0 && $litri_bursa > 0) ? $litri_bursa * $pret_mediu : 0.0;

// Bursă venituri lunare (pentru grafic)
$bursa_lunar_inc = [];
$blr = $conn->query("
    SELECT DATE_FORMAT(b.data_start,'%Y-%m') AS luna,
           COALESCE(SUM($sqlBursaTva),0) AS inc
    FROM bursa b LEFT JOIN bursa_locatii l ON l.bursa_id=b.id
    WHERE b.data_start BETWEEN '$esc_start' AND '$esc_end' $wh_bursa
    GROUP BY luna ORDER BY luna
");
if ($blr) while ($row = $blr->fetch_assoc()) $bursa_lunar_inc[$row['luna']] = (float)$row['inc'];

/* ══════════════════════════════════════════════
   4) ALIMENTĂRI CARBURANT
══════════════════════════════════════════════ */
$ra = $conn->query("
    SELECT COALESCE(SUM(a.litri),0) AS litri_al,
           COALESCE(SUM($sqlCarbTva),0) AS cost_al
    FROM alimentari_carburant a
    WHERE a.data_alimentare BETWEEN '$esc_start' AND '$esc_end' $wh_alim
")->fetch_assoc();

$litri_alimentari = (float)($ra['litri_al'] ?? 0);
$cost_alimentari  = (float)($ra['cost_al']  ?? 0);

$fuel_lunar_cost = [];
$fl = $conn->query("
    SELECT DATE_FORMAT(a.data_alimentare,'%Y-%m') AS luna,
           COALESCE(SUM($sqlCarbTva),0) AS cost_cb
    FROM alimentari_carburant a
    WHERE a.data_alimentare BETWEEN '$esc_start' AND '$esc_end' $wh_alim
    GROUP BY luna ORDER BY luna
");
if ($fl) while ($row = $fl->fetch_assoc()) $fuel_lunar_cost[$row['luna']] = (float)$row['cost_cb'];

/* ══════════════════════════════════════════════
   5) ADBLUE + FRIG
══════════════════════════════════════════════ */
$rblue = $conn->query("
    SELECT COALESCE(SUM(litri),0) AS litri_ab, COALESCE(SUM($sqlAdblue),0) AS cost_ab
    FROM alimentari_adblue WHERE data_alimentare BETWEEN '$esc_start' AND '$esc_end' $wh_masini
")->fetch_assoc();
$litri_adblue = (float)($rblue['litri_ab'] ?? 0);
$cost_adblue  = (float)($rblue['cost_ab']  ?? 0);

$rfrig = $conn->query("
    SELECT COALESCE(SUM(cantitate),0) AS l, COALESCE(SUM($sqlFrig),0) AS c
    FROM alimentari_remorci WHERE data_alimentare BETWEEN '$esc_start' AND '$esc_end'
")->fetch_assoc();
$litri_frig = (float)($rfrig['l'] ?? 0);
$cost_frig  = (float)($rfrig['c'] ?? 0);

// Cost lunar adblue + frig (pentru graficul de profit lunar)
$adblue_frig_lunar = [];
$ablr = $conn->query("
    SELECT DATE_FORMAT(data_alimentare,'%Y-%m') AS luna,
           COALESCE(SUM($sqlAdblue),0) AS cost
    FROM alimentari_adblue
    WHERE data_alimentare BETWEEN '$esc_start' AND '$esc_end' $wh_masini
    GROUP BY luna
");
if ($ablr) while ($row = $ablr->fetch_assoc()) $adblue_frig_lunar[$row['luna']] = (float)$row['cost'];

$friglr = $conn->query("
    SELECT DATE_FORMAT(data_alimentare,'%Y-%m') AS luna,
           COALESCE(SUM($sqlFrig),0) AS cost
    FROM alimentari_remorci
    WHERE data_alimentare BETWEEN '$esc_start' AND '$esc_end'
    GROUP BY luna
");
if ($friglr) while ($row = $friglr->fetch_assoc())
    $adblue_frig_lunar[$row['luna']] = ($adblue_frig_lunar[$row['luna']] ?? 0) + (float)$row['cost'];

/* ══════════════════════════════════════════════
   6) CONSUM CORECT DIN ALIMENTĂRI
══════════════════════════════════════════════ */
$between             = dash_consum_intre_alimentari($conn, $ids_selectate, $filter_start, $filter_end);
$consum_intre_alim   = (float)$between['consum'];
$segmente_alimentari = $between['segmente'];

$cost_pe_km = ($km_curse > 0 && $cost_alimentari > 0) ? round($cost_alimentari / $km_curse, 3) : 0.0;

$consum_pe_perioada = [];
$today = date('Y-m-d');
foreach ([7, 30, 90, 365] as $zile) {
    $from = date('Y-m-d', strtotime("-$zile days"));
    $b    = dash_consum_intre_alimentari($conn, $ids_selectate, $from, $today);
    $rc   = $conn->query("
        SELECT COALESCE(SUM(litri*pret_litru),0) AS cost, COALESCE(SUM(litri),0) AS l
        FROM alimentari_carburant
        WHERE data_alimentare BETWEEN '$from' AND '$today'
        " . dash_in_clause('masina_id', $ids_selectate, ' AND ')
    )->fetch_assoc();
    $km_p = (float)$b['km'];
    $consum_pe_perioada[$zile] = [
        'cons'    => (float)$b['consum'],
        'cost_km' => ($km_p > 0 && (float)($rc['cost']??0) > 0) ? round((float)$rc['cost'] / $km_p, 3) : 0.0,
    ];
}

/* ══════════════════════════════════════════════
   7) DAUNE
══════════════════════════════════════════════ */
$total_daune     = (float)$conn->query("SELECT COALESCE(SUM(valoare),0) AS t FROM daune WHERE data_daunei BETWEEN '$esc_start' AND '$esc_end'")->fetch_assoc()['t'];
$total_daune_ang = (float)$conn->query("SELECT COALESCE(SUM($sqlDauneTva),0) AS t FROM angajati_daune WHERE data BETWEEN '$esc_start' AND '$esc_end'")->fetch_assoc()['t'];
$daune_total     = $total_daune + $total_daune_ang;

$dauneDet = []; $dd = $conn->query("SELECT * FROM daune WHERE data_daunei BETWEEN '$esc_start' AND '$esc_end' ORDER BY data_daunei DESC LIMIT 100");
if ($dd) while ($r2 = $dd->fetch_assoc()) $dauneDet[] = $r2;
$dauneAngDet = []; $da = $conn->query("SELECT * FROM angajati_daune WHERE data BETWEEN '$esc_start' AND '$esc_end' ORDER BY data DESC LIMIT 100");
if ($da) while ($r2 = $da->fetch_assoc()) $dauneAngDet[] = $r2;

/* ══════════════════════════════════════════════
   8) DOCUMENTE (amortizat)
══════════════════════════════════════════════ */
$cost_doc_total = 0.0; $costuri_detaliate = []; $docsDet = [];
$dr = $conn->query("
    SELECT d.id, d.tip, d.valoare$_docTvaSelect, d.data_inceput, d.data_expirare,
           m.numar_inmatriculare AS masina_nr, r.numar_inmatriculare AS remorca_nr
    FROM documente d
    LEFT JOIN masini  m ON m.id=d.masina_id
    LEFT JOIN remorci r ON r.id=d.remorca_id
    WHERE d.activ=1 AND d.valoare > 0
      AND d.data_expirare IS NOT NULL
      AND (d.data_inceput IS NULL OR d.data_inceput <= '$esc_end')
      AND d.data_expirare >= '$esc_start'
      $wh_doc
    ORDER BY d.tip, d.data_inceput DESC
");
if ($dr) while ($d2 = $dr->fetch_assoc()) {
    $valDoc = (!$show_fara_tva && !empty($d2['are_tva'])) ? (float)($d2['valoare_cu_tva'] ?? $d2['valoare']) : (float)$d2['valoare'];

    // Fallback documente vechi fără dată de început: presupunem valabilitate de 1 an
    $docStart = $d2['data_inceput'];
    if (!$docStart) {
        $docStart = date('Y-m-d', strtotime($d2['data_expirare'] . ' -1 year +1 day'));
        if ($docStart > $esc_end) continue;
        $d2['data_inceput'] = $docStart . ' (estimat)';
    }

    $partial = dash_calc_amortizare($docStart, $d2['data_expirare'], $valDoc, $filter_start, $filter_end);
    $tip = $d2['tip'] ?? '?';
    $costuri_detaliate[$tip] = ($costuri_detaliate[$tip] ?? 0) + $partial;
    $cost_doc_total += $partial;
    $d2['amortizat'] = $partial;
    $docsDet[] = $d2;
}

/* CMR (asigurare_cmr) — amortizat pe perioadă, inclus la Documente */
$wh_cmr = dash_in_clause('ac.masina_id', $ids_selectate);
$cr = $conn->query("
    SELECT ac.id, ac.valoare, ac.data_start, ac.data_end, ac.nr_polita,
           m.numar_inmatriculare AS masina_nr
    FROM asigurare_cmr ac
    LEFT JOIN masini m ON m.id=ac.masina_id
    WHERE ac.valoare > 0
      AND ac.data_start IS NOT NULL AND ac.data_end IS NOT NULL
      AND ac.data_start <= '$esc_end' AND ac.data_end >= '$esc_start'
      $wh_cmr
    ORDER BY ac.data_start DESC
");
if ($cr) while ($c2 = $cr->fetch_assoc()) {
    $partial = dash_calc_amortizare($c2['data_start'], $c2['data_end'], (float)$c2['valoare'], $filter_start, $filter_end);
    $costuri_detaliate['cmr'] = ($costuri_detaliate['cmr'] ?? 0) + $partial;
    $cost_doc_total += $partial;
    $docsDet[] = [
        'id'            => $c2['id'],
        'tip'           => 'cmr',
        'valoare'       => $c2['valoare'],
        'data_inceput'  => $c2['data_start'],
        'data_expirare' => $c2['data_end'],
        'masina_nr'     => $c2['masina_nr'],
        'remorca_nr'    => null,
        'amortizat'     => $partial,
    ];
}

/* ══════════════════════════════════════════════
   9) MENTENANȚĂ (amortizat)
══════════════════════════════════════════════ */
$cost_mentenanta = 0.0; $mentDet = [];
$mr = $conn->query("
    SELECT f.id, f.data, f.data_amortizare, f.cost_piese, f.cost_manopera$_mentTvaSelect, f.descriere,
           m.numar_inmatriculare AS masina_nr
    FROM mentenanta f LEFT JOIN masini m ON m.id=f.masina_id
    WHERE 1=1 $wh_ment
      AND ((f.data_amortizare IS NULL AND f.data BETWEEN '$esc_start' AND '$esc_end')
        OR (f.data_amortizare IS NOT NULL AND f.data <= '$esc_end' AND f.data_amortizare >= '$esc_start'))
    ORDER BY f.data DESC
");
if ($mr) while ($m2 = $mr->fetch_assoc()) {
    $ct = (float)($m2['cost_piese']??0) + (float)($m2['cost_manopera']??0);
    if (!$show_fara_tva && !empty($m2['are_tva']) && !empty($m2['total_cu_tva'])) $ct = (float)$m2['total_cu_tva'];
    if ($ct <= 0) continue;
    $partial = !empty($m2['data_amortizare'])
        ? dash_calc_amortizare($m2['data'], $m2['data_amortizare'], $ct, $filter_start, $filter_end)
        : $ct;
    $cost_mentenanta += $partial;
    $m2['cost_total'] = $ct; $m2['amortizat'] = $partial;
    $mentDet[] = $m2;
}

/* ══════════════════════════════════════════════
   10) CHELTUIELI ADMIN
══════════════════════════════════════════════ */
$admin_luni = []; $admin_total_arr = [];
$ar = $conn->query("SELECT DATE_FORMAT(data_cheltuiala,'%Y-%m') AS luna, COALESCE(SUM($sqlAdminTva),0) AS tot FROM cheltuieli_admin WHERE data_cheltuiala BETWEEN '$esc_start' AND '$esc_end' GROUP BY luna ORDER BY luna");
if ($ar) while ($row = $ar->fetch_assoc()) { $admin_luni[] = $row['luna']; $admin_total_arr[] = (float)$row['tot']; }
$total_admin = array_sum($admin_total_arr);
$adminDet = []; $adr = $conn->query("SELECT * FROM cheltuieli_admin WHERE data_cheltuiala BETWEEN '$esc_start' AND '$esc_end' ORDER BY data_cheltuiala DESC LIMIT 300");
if ($adr) while ($row = $adr->fetch_assoc()) $adminDet[] = $row;

/* ══════════════════════════════════════════════
   11) SALARII (tabel `salarii`, structura nouă)
══════════════════════════════════════════════ */
$salarii_luni = []; $salarii_costuri = [];
$sr = $conn->query("SELECT SUBSTRING(luna,1,7) AS luna, COALESCE(SUM(salariu_brut),0) AS tot FROM salarii WHERE SUBSTRING(luna,1,7) BETWEEN '$start_month' AND '$end_month' GROUP BY SUBSTRING(luna,1,7) ORDER BY 1");
if ($sr) while ($row = $sr->fetch_assoc()) {
    // Prorata pe zile: la perioade parțiale (ex. o săptămână) se ia fracția din salariul lunii
    $fr = dash_luna_fractiune($row['luna'], $filter_start, $filter_end);
    $salarii_luni[] = $row['luna'];
    $salarii_costuri[] = (float)$row['tot'] * $fr;
}
$total_salarii = array_sum($salarii_costuri);

$salariiDet = [];
$sdr = $conn->query("SELECT * FROM salarii WHERE SUBSTRING(luna,1,7) BETWEEN '$start_month' AND '$end_month' ORDER BY luna DESC LIMIT 300");
if ($sdr) while ($row = $sdr->fetch_assoc()) {
    $key = $row['sofer_id'] ?? '';
    if (strpos($key,'SOF-')===0) { $id2=intval(str_replace('SOF-','',$key)); $nm=$conn->query("SELECT nume FROM soferi WHERE id=$id2")->fetch_assoc(); $row['angajat_nume']=$nm['nume']??'-'; $row['tip']='Șofer'; }
    elseif (strpos($key,'ANG-')===0) { $id2=intval(str_replace('ANG-','',$key)); $nm=$conn->query("SELECT nume FROM angajati WHERE id=$id2")->fetch_assoc(); $row['angajat_nume']=$nm['nume']??'-'; $row['tip']='Angajat'; }
    else { $row['angajat_nume']='-'; $row['tip']='-'; }
    $salariiDet[] = $row;
}

/* ══════════════════════════════════════════════
   12) FACTURI
══════════════════════════════════════════════ */
$sqlFacturiTva = $show_fara_tva ? "total" : "IFNULL(total_cu_tva,total)";
$rf = $conn->query("SELECT COALESCE(SUM($sqlFacturiTva),0) AS tot FROM facturi WHERE data_factura BETWEEN '$esc_start' AND '$esc_end'")->fetch_assoc();
$total_facturi = (float)($rf['tot'] ?? 0);
$facturiDet = []; $fdr = $conn->query("SELECT f.*, c.nume AS cat FROM facturi f LEFT JOIN birocratie_categorii c ON c.id=f.categorie_id WHERE f.data_factura BETWEEN '$esc_start' AND '$esc_end' ORDER BY f.data_factura DESC LIMIT 200");
if ($fdr) while ($row = $fdr->fetch_assoc()) $facturiDet[] = $row;

// Cost lunar facturi (pentru graficul de profit lunar)
$facturi_lunar = [];
$flr2 = $conn->query("SELECT DATE_FORMAT(data_factura,'%Y-%m') AS luna, COALESCE(SUM($sqlFacturiTva),0) AS cost FROM facturi WHERE data_factura BETWEEN '$esc_start' AND '$esc_end' GROUP BY luna ORDER BY luna");
if ($flr2) while ($row = $flr2->fetch_assoc()) $facturi_lunar[$row['luna']] = (float)$row['cost'];

/* ══════════════════════════════════════════════
   13) TOTALE & PROFIT
══════════════════════════════════════════════ */
$venituri_total           = $venituri + $incasare_bursa;
$total_combustibil_all    = $cost_alimentari + $cost_adblue + $cost_frig;
$total_cheltuieli_tehnice = $cost_mentenanta + $cost_doc_total + $chelt_supl;
$total_cheltuieli         = $total_combustibil_all + $total_cheltuieli_tehnice
                           + $total_salarii + $total_admin + $total_facturi + $daune_total;

$profit_tehnic = $venituri_total - $total_combustibil_all - $total_cheltuieli_tehnice;
$profit_final  = $venituri_total - $total_cheltuieli;

/* ══════════════════════════════════════════════
   14) DATE GRAFICE
══════════════════════════════════════════════ */
$luni_labels = []; $luni_venituri = []; $luni_chelt_supl_arr = [];
$plr = $conn->query("
    SELECT DATE_FORMAT(c.data,'%Y-%m') AS luna,
           COALESCE(SUM($incExpr),0) AS ven,
           COALESCE(SUM(IFNULL(c.cheltuieli_suplimentare,0)),0) AS ch
    FROM curse c WHERE ($incExpr)>0 AND c.data BETWEEN '$esc_start' AND '$esc_end' $wh_curse
    GROUP BY luna ORDER BY luna
");
if ($plr) while ($row = $plr->fetch_assoc()) {
    $luna = $row['luna'];
    $luni_labels[] = $luna;
    // Venituri = curse + bursa pentru luna respectivă
    $luni_venituri[] = (float)$row['ven'] + ($bursa_lunar_inc[$luna] ?? 0);
    $luni_chelt_supl_arr[] = (float)$row['ch'];
}

// Calcul profit lunar complet: venituri - combustibil - adblue/frig - salarii - admin - facturi - chelt_supl
$luni_profit = [];
foreach ($luni_labels as $k => $luna) {
    $ven  = $luni_venituri[$k];
    $cost = ($fuel_lunar_cost[$luna] ?? 0)
          + ($adblue_frig_lunar[$luna] ?? 0)
          + ($facturi_lunar[$luna] ?? 0)
          + ($luni_chelt_supl_arr[$k] ?? 0);
    $si = array_search($luna, $salarii_luni);
    $cost += $si !== false ? $salarii_costuri[$si] : 0;
    $ai = array_search($luna, $admin_luni);
    $cost += $ai !== false ? $admin_total_arr[$ai] : 0;
    $luni_profit[] = round($ven - $cost, 2);
}

$top_labels = []; $top_vals = [];
$tcr = $conn->query("
    SELECT m.numar_inmatriculare AS camion, COALESCE(SUM(($incExpr)-IFNULL(c.cheltuieli_suplimentare,0)),0) AS p
    FROM curse c LEFT JOIN masini m ON m.id=c.camion_id
    WHERE ($incExpr)>0 AND c.data BETWEEN '$esc_start' AND '$esc_end' $wh_curse
    GROUP BY c.camion_id ORDER BY p DESC LIMIT 10
");
if ($tcr) while ($row = $tcr->fetch_assoc()) { $top_labels[] = $row['camion']??'N/A'; $top_vals[] = (float)$row['p']; }

$pie_labels = ['Combustibil', 'Adblue', 'Frig/agregat', 'Mentenanță', 'Documente', 'Chelt.supl.', 'Salarii', 'Admin', 'Facturi', 'Daune'];
$pie_values = [$cost_alimentari, $cost_adblue, $cost_frig, $cost_mentenanta, $cost_doc_total, $chelt_supl, $total_salarii, $total_admin, $total_facturi, $daune_total];

$km_lunar = [];
$klr = $conn->query("SELECT DATE_FORMAT(c.data,'%Y-%m') AS luna, COALESCE(SUM(km),0) AS km FROM curse c WHERE c.data BETWEEN '$esc_start' AND '$esc_end' $wh_curse GROUP BY luna");
if ($klr) while ($row = $klr->fetch_assoc()) $km_lunar[$row['luna']] = (float)$row['km'];

$luni_cost_km = array_values(array_unique(array_merge(array_keys($fuel_lunar_cost), array_keys($km_lunar))));
sort($luni_cost_km);
$cost_km_vals = [];
foreach ($luni_cost_km as $luna) {
    $c2 = $fuel_lunar_cost[$luna] ?? 0;
    $k2 = $km_lunar[$luna] ?? 0;
    $cost_km_vals[] = ($k2 > 0 && $c2 > 0) ? round($c2 / $k2, 3) : 0;
}

$luni_chelt_all = array_values(array_unique(array_merge($admin_luni, $salarii_luni)));
sort($luni_chelt_all);
$stack_sal = []; $stack_adm = [];
foreach ($luni_chelt_all as $l) {
    $ai = array_search($l, $admin_luni);   $stack_adm[] = $ai!==false ? $admin_total_arr[$ai] : 0;
    $si = array_search($l, $salarii_luni); $stack_sal[] = $si!==false ? $salarii_costuri[$si]  : 0;
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="UTF-8">
<title>Dashboard Financiar</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    body { background: #f1f5f9; }
    .card { background:white; border-radius:12px; box-shadow:0 1px 4px rgba(0,0,0,.07); padding:20px; }

    /* ── Hero header (bandă superioară) ── */
    @keyframes dashFadeIn { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:translateY(0); } }
    .dash-hero {
        position:relative; overflow:hidden;
        background:linear-gradient(135deg,#0B1120,#111827 55%,#0B1120);
        border-radius:20px; padding:30px 32px; margin-bottom:20px;
        box-shadow:0 12px 34px rgba(2,6,23,.25);
        animation:dashFadeIn .5s ease-out;
        font-family:'Poppins',-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;
    }
    .dash-hero::before {
        content:''; position:absolute; inset:0; pointer-events:none;
        background:radial-gradient(480px 220px at 15% 0%, rgba(99,102,241,.28), transparent 60%),
                   radial-gradient(420px 200px at 100% 100%, rgba(16,185,129,.16), transparent 60%);
    }
    .dash-hero-inner { position:relative; display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:16px; }
    .dash-hero h1 {
        font-size:1.7rem; font-weight:700; margin:0; letter-spacing:-0.02em;
        background:linear-gradient(to bottom,#ffffff,#ffffff,rgba(255,255,255,.65));
        -webkit-background-clip:text; background-clip:text; -webkit-text-fill-color:transparent;
    }
    .dash-pill {
        display:inline-flex; align-items:center; gap:6px; margin-top:12px;
        padding:6px 14px; border-radius:999px; border:1px solid rgba(255,255,255,.14);
        background:rgba(255,255,255,.06); backdrop-filter:blur(6px);
        font-size:.76rem; color:rgba(255,255,255,.75); flex-wrap:wrap;
    }
    .dash-hero-actions { display:flex; gap:10px; flex-wrap:wrap; }
    .btn-gradient, .btn-ghost-dark {
        display:inline-flex; align-items:center; gap:6px; text-decoration:none;
        font-family:'Poppins',sans-serif; font-weight:600; font-size:.82rem;
        padding:9px 18px; border-radius:9px; transition:transform .15s,filter .15s;
        border:none; cursor:pointer;
    }
    .btn-gradient {
        background:linear-gradient(135deg,#fff,#fff 60%,rgba(255,255,255,.7));
        color:#0B1120;
    }
    .btn-gradient:hover { transform:translateY(-1px); filter:brightness(1.05); }
    .btn-ghost-dark {
        background:rgba(255,255,255,.08); color:#fff; border:1px solid rgba(255,255,255,.16);
    }
    .btn-ghost-dark:hover { background:rgba(255,255,255,.14); }

    /* ── Layout sidebar + conținut ── */
    .dash-layout { display:flex; gap:22px; align-items:flex-start; }
    .dash-main { flex:1; min-width:0; }
    .dash-sidebar {
        flex-shrink:0; width:196px; position:sticky; top:78px;
        display:flex; flex-direction:column; gap:2px;
        background:white; border-radius:12px; box-shadow:0 1px 4px rgba(0,0,0,.07);
        padding:14px 10px; max-height:calc(100vh - 96px); overflow-y:auto;
    }
    .dash-sidebar-title {
        font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.06em;
        color:#9ca3af; padding:4px 10px 8px;
    }
    .dash-sidebar a {
        display:block; padding:9px 10px; border-radius:8px; text-decoration:none;
        font-size:.82rem; font-weight:500; color:#374151; transition:background .15s,color .15s;
        white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
    }
    .dash-sidebar a:hover { background:#f1f5f9; }
    .dash-sidebar a.active { background:#eff6ff; color:#1d4ed8; font-weight:700; }
    @media (max-width:1023px) {
        .dash-layout { display:block; }
        .dash-sidebar {
            position:static; width:auto; max-height:none; overflow:visible;
            flex-direction:row; flex-wrap:wrap; margin-bottom:16px;
        }
        .dash-sidebar-title { display:none; }
        .dash-sidebar a { flex:1 1 auto; text-align:center; }
    }
    .kpi-val { font-size:1.75rem; font-weight:700; line-height:1.1; }
    .kpi-sub { font-size:.78rem; margin-top:4px; opacity:.7; }
    .kpi-label { font-size:.7rem; font-weight:600; text-transform:uppercase; letter-spacing:.05em; opacity:.65; margin-bottom:4px; }
    .sect-title { font-size:1rem; font-weight:700; color:#374151; margin-bottom:12px; }
    details > summary { list-style:none; cursor:pointer; user-select:none; }
    details > summary::-webkit-details-marker { display:none; }
    details > summary::before { content:'▶ '; font-size:.7em; color:#9ca3af; }
    details[open] > summary::before { content:'▼ '; }
    table { width:100%; border-collapse:collapse; font-size:.82rem; }
    th { padding:8px 12px; text-align:left; font-weight:600; font-size:.72rem; text-transform:uppercase; letter-spacing:.04em; background:#f8fafc; color:#64748b; }
    td { padding:8px 12px; border-top:1px solid #f1f5f9; color:#374151; }
    tr:hover td { background:#fafafa; }
    .badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:.72rem; font-weight:600; }
    .green { color:#059669; } .red { color:#dc2626; } .blue { color:#2563eb; }
</style>
</head>
<body>
<?php include "../../layout/header.php"; ?>

<div style="max-width:1400px;margin:0 auto;padding:24px 16px 60px">

<!-- HERO HEADER -->
<div class="dash-hero">
    <div class="dash-hero-inner">
        <div>
            <h1>Dashboard Financiar</h1>
            <div class="dash-pill">
                <span><?= htmlspecialchars($filter_start) ?> → <?= htmlspecialchars($filter_end) ?></span>
                <span style="opacity:.4">·</span>
                <span><?= $ids_selectate ? count($ids_selectate).' camion(e) selectate' : 'Toate camioanele' ?></span>
                <span style="opacity:.4">·</span>
                <span style="font-weight:700;color:<?= $show_fara_tva ? '#fdba74' : '#6ee7b7' ?>">
                    <?= $show_fara_tva ? 'sume fără TVA' : 'sume cu TVA' ?>
                </span>
            </div>
        </div>
        <div class="dash-hero-actions">
            <a href="export_pdf.php?<?= http_build_query($_GET) ?>" class="btn-ghost-dark">⬇ Export PDF</a>
            <a href="export_excel.php?<?= http_build_query($_GET) ?>" class="btn-gradient">⬇ Export Excel</a>
        </div>
    </div>
</div>

<!-- FILTRE -->
<div class="card" style="margin-bottom:20px">
    <form method="GET">
    <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end;margin-bottom:16px">
        <div>
            <label style="display:block;font-size:.78rem;font-weight:600;color:#374151;margin-bottom:4px">Data început</label>
            <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>"
                   style="border:1px solid #d1d5db;border-radius:8px;padding:7px 12px;font-size:.85rem;color:#111827">
        </div>
        <div>
            <label style="display:block;font-size:.78rem;font-weight:600;color:#374151;margin-bottom:4px">Data sfârșit</label>
            <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>"
                   style="border:1px solid #d1d5db;border-radius:8px;padding:7px 12px;font-size:.85rem;color:#111827">
        </div>
        <div>
            <label style="display:block;font-size:.78rem;font-weight:600;color:#374151;margin-bottom:4px">&nbsp;</label>
            <label style="display:flex;align-items:center;gap:6px;background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;padding:8px 14px;cursor:pointer;font-size:.85rem;font-weight:600;color:#9a3412">
                <input type="checkbox" name="fara_tva" value="1" <?= $show_fara_tva ? 'checked' : '' ?>
                       style="width:15px;height:15px;accent-color:#ea580c">
                Sume fără TVA
            </label>
        </div>
        <button style="background:#2563eb;color:white;border:none;padding:8px 20px;border-radius:8px;font-weight:600;font-size:.85rem;cursor:pointer">Aplică</button>
        <a href="?" style="background:#f1f5f9;color:#374151;padding:8px 16px;border-radius:8px;text-decoration:none;font-size:.85rem;font-weight:600">Resetează</a>
    </div>
    <div style="margin-bottom:8px">
        <span style="font-size:.78rem;font-weight:600;color:#374151;display:block;margin-bottom:8px">Camioane:</span>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            <?php $camioane_rs->data_seek(0); while ($c2 = $camioane_rs->fetch_assoc()): ?>
            <label style="display:flex;align-items:center;gap:6px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:5px 12px;cursor:pointer;font-size:.82rem;font-weight:500;color:#374151;<?= in_array((int)$c2['id'],$ids_selectate)?'border-color:#2563eb;background:#eff6ff;color:#1d4ed8':'' ?>">
                <input type="checkbox" name="camioane[]" value="<?= $c2['id'] ?>"
                       <?= in_array((int)$c2['id'],$ids_selectate)?'checked':'' ?>
                       style="width:14px;height:14px;accent-color:#2563eb">
                <?= htmlspecialchars($c2['numar_inmatriculare']) ?>
            </label>
            <?php endwhile; ?>
        </div>
    </div>
    <p style="font-size:.72rem;color:#9ca3af;margin-top:8px">Filtrul pe camioane se aplică la Curse, Bursă, Mentenanță, Documente, Alimentări. Salariile și cheltuielile admin sunt la nivel de companie.</p>
    </form>
</div>

<!-- LAYOUT: SIDEBAR + CONȚINUT -->
<div class="dash-layout">

<nav class="dash-sidebar" aria-label="Navigare rapidă dashboard">
    <div class="dash-sidebar-title">Salt rapid</div>
    <a href="#sec-kpi" data-sec="sec-kpi">📊 Indicatori cheie</a>
    <a href="#sec-consum" data-sec="sec-consum">⛽ Consum recent</a>
    <a href="#sec-rezumat" data-sec="sec-rezumat">📋 Rezumat financiar</a>
    <a href="#sec-grafice" data-sec="sec-grafice">📈 Grafice</a>
    <a href="#sec-detalii" data-sec="sec-detalii">🗂 Detalii pe categorii</a>
    <a href="#sec-calculator" data-sec="sec-calculator">🧮 Calculator profit</a>
</nav>

<div class="dash-main">

<section id="sec-kpi" style="scroll-margin-top:90px">

<!-- KPI ROW 1: Principale -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-bottom:12px">

    <div class="card" style="border-left:4px solid #10b981">
        <div class="kpi-label" style="color:#059669">Venituri totale</div>
        <div class="kpi-val green"><?= number_format($venituri_total, 0, ',', '.') ?> lei</div>
        <div class="kpi-sub">Curse: <?= number_format($venituri,0,',','.') ?> lei &nbsp;·&nbsp; <?= $nr_curse ?> curse &nbsp;·&nbsp; <?= number_format($km_curse,0,',','.') ?> km</div>
        <?php if ($nr_burse || $incasare_bursa > 0): ?>
        <div class="kpi-sub">Bursă: <?= number_format($incasare_bursa,0,',','.') ?> lei &nbsp;·&nbsp; <?= $nr_burse ?> burse &nbsp;·&nbsp; <?= number_format($km_bursa,0,',','.') ?> km</div>
        <?php endif; ?>
    </div>

    <div class="card" style="border-left:4px solid #ef4444">
        <div class="kpi-label" style="color:#dc2626">Total cheltuieli</div>
        <div class="kpi-val red"><?= number_format($total_cheltuieli, 0, ',', '.') ?> lei</div>
        <div class="kpi-sub">Toate categoriile</div>
    </div>

    <div class="card" style="border-left:4px solid <?= $profit_tehnic>=0?'#3b82f6':'#f97316' ?>">
        <div class="kpi-label" style="color:<?= $profit_tehnic>=0?'#2563eb':'#ea580c' ?>">Profit tehnic</div>
        <div class="kpi-val <?= $profit_tehnic>=0?'blue':'' ?>" style="<?= $profit_tehnic<0?'color:#ea580c':'' ?>"><?= number_format($profit_tehnic,0,',','.') ?> lei</div>
        <div class="kpi-sub">Venituri totale − combustibil − tehnice</div>
        <?php if ($km_curse>0&&$profit_tehnic!=0): ?>
        <div class="kpi-sub"><?= number_format($profit_tehnic/($km_curse+$km_bursa),2) ?> lei/km</div>
        <?php endif; ?>
    </div>

    <div class="card" style="border-left:4px solid <?= $profit_final>=0?'#8b5cf6':'#dc2626' ?>">
        <div class="kpi-label" style="color:<?= $profit_final>=0?'#7c3aed':'#dc2626' ?>">Profit final</div>
        <div class="kpi-val" style="color:<?= $profit_final>=0?'#7c3aed':'#dc2626' ?>"><?= number_format($profit_final,0,',','.') ?> lei</div>
        <div class="kpi-sub">Venituri − TOATE cheltuielile</div>
    </div>

</div>

<!-- KPI ROW 2: Combustibil & Consum -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:12px">

    <div class="card" style="border-left:4px solid #f59e0b">
        <div class="kpi-label" style="color:#d97706">Combustibil (alimentări)</div>
        <div class="kpi-val" style="color:#92400e"><?= number_format($cost_alimentari,0,',','.') ?> lei</div>
        <div class="kpi-sub"><?= number_format($litri_alimentari,0,',','.') ?> L alimentați</div>
    </div>

    <div class="card" style="border-left:4px solid #06b6d4">
        <div class="kpi-label" style="color:#0891b2">Adblue + Frig (agregat)</div>
        <div class="kpi-val" style="color:#0e7490"><?= number_format($cost_adblue+$cost_frig,0,',','.') ?> lei</div>
        <div class="kpi-sub">Adblue: <?= number_format($litri_adblue,0) ?> L · <?= number_format($cost_adblue,0,',','.') ?> lei</div>
        <div class="kpi-sub">Frig: <?= number_format($litri_frig,0) ?> L · <?= number_format($cost_frig,0,',','.') ?> lei</div>
    </div>

    <div class="card" style="border-left:4px solid #e2e8f0">
        <div class="kpi-label" style="color:#64748b">Consum real (alimentări)</div>
        <div class="kpi-val" style="color:#1e293b"><?= $consum_intre_alim>0 ? $consum_intre_alim.' L/100km' : '—' ?></div>
        <div class="kpi-sub">Litri anteriori ÷ km parcurși</div>
    </div>

    <div class="card" style="border-left:4px solid #e2e8f0">
        <div class="kpi-label" style="color:#64748b">Cost combustibil / km</div>
        <div class="kpi-val" style="color:#1e293b"><?= $cost_pe_km>0 ? $cost_pe_km.' lei/km' : '—' ?></div>
        <div class="kpi-sub">Cost alimentări ÷ km curse</div>
    </div>

    <!-- KPI ROW 3: Operaționale (aceeași grilă, mai puțin spațiu pierdut între rânduri) -->
    <div class="card">
        <div class="kpi-label" style="color:#475569">Salarii</div>
        <div class="kpi-val" style="color:#1e293b"><?= number_format($total_salarii,0,',','.') ?> lei</div>
        <div class="kpi-sub"><?= count($salariiDet) ?> înregistrări</div>
    </div>

    <div class="card">
        <div class="kpi-label" style="color:#475569">Cheltuieli administrative</div>
        <div class="kpi-val" style="color:#1e293b"><?= number_format($total_admin,0,',','.') ?> lei</div>
        <div class="kpi-sub"><?= count($adminDet) ?> cheltuieli</div>
    </div>

    <div class="card">
        <div class="kpi-label" style="color:#475569">Facturi</div>
        <div class="kpi-val" style="color:#1e293b"><?= number_format($total_facturi,0,',','.') ?> lei</div>
        <div class="kpi-sub"><?= count($facturiDet) ?> facturi</div>
    </div>

    <div class="card">
        <div class="kpi-label" style="color:#b91c1c">Daune</div>
        <div class="kpi-val red"><?= number_format($daune_total,0,',','.') ?> lei</div>
        <div class="kpi-sub">Mașini: <?= number_format($total_daune,0,',','.') ?> · Angajați: <?= number_format($total_daune_ang,0,',','.') ?></div>
    </div>

</div>

</section><!-- /sec-kpi -->

<!-- CONSUM PE PERIOADE -->
<div class="card" id="sec-consum" style="margin-bottom:20px;scroll-margin-top:90px">
    <div class="sect-title">Consum mediu recent</div>
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:12px">
        <?php foreach ([7,30,90,365] as $z):
            $info = $consum_pe_perioada[$z]; ?>
        <div style="text-align:center;border:1px solid #f1f5f9;border-radius:10px;padding:16px">
            <div style="font-size:.7rem;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin-bottom:8px">Ultimele <?= $z ?> zile</div>
            <div style="font-size:1.5rem;font-weight:700;color:<?= $info['cons']>0?'#2563eb':'#d1d5db' ?>"><?= $info['cons']>0?$info['cons']:'—' ?></div>
            <div style="font-size:.72rem;color:#9ca3af">L/100km</div>
            <div style="font-size:.82rem;font-weight:600;color:#374151;margin-top:4px"><?= $info['cost_km']>0?$info['cost_km'].' lei/km':'—' ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- REZUMAT COSTURI + PIE -->
<div id="sec-rezumat" style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;scroll-margin-top:90px">
    <div class="card">
        <div class="sect-title">Rezumat financiar</div>
        <table style="font-size:.83rem">
        <?php
        $rows_tbl = [
            ['Venituri curse (cu încasare)', $venituri, '#059669', false],
            $incasare_bursa > 0 ? ['Venituri bursă', $incasare_bursa, '#059669', false] : null,
            ['TOTAL VENITURI', $venituri_total, '#059669', true],
            null,
            ['Combustibil (alimentări reale)', $cost_alimentari, '#dc2626', false],
            ['Adblue', $cost_adblue, '#dc2626', false],
            ['Combustibil frig/agregat', $cost_frig, '#dc2626', false],
            ['Mentenanță (amortizat)', $cost_mentenanta, '#dc2626', false],
            ['Documente (amortizat)', $cost_doc_total, '#dc2626', false],
            ['Chelt. suplimentare curse', $chelt_supl, '#dc2626', false],
            ['Salarii (salariu brut)', $total_salarii, '#dc2626', false],
            ['Cheltuieli administrative', $total_admin, '#dc2626', false],
            ['Facturi', $total_facturi, '#dc2626', false],
            ['Daune', $daune_total, '#b91c1c', false],
            null,
            ['TOTAL CHELTUIELI', $total_cheltuieli, '#dc2626', true],
            ['PROFIT FINAL', $profit_final, $profit_final>=0?'#059669':'#dc2626', true],
        ];
        foreach ($rows_tbl as $row) {
            if ($row === null) { echo "<tr><td colspan='2' style='height:8px;border-top:none'></td></tr>"; continue; }
            [$lbl, $val, $clr, $bold] = $row;
            $fw = $bold ? '700' : '400';
            echo "<tr><td style='padding:5px 4px;border-top:1px solid #f1f5f9;font-weight:$fw'>$lbl</td><td style='padding:5px 4px;text-align:right;font-weight:$fw;color:$clr;border-top:1px solid #f1f5f9'>".number_format($val,2)." lei</td></tr>";
        }
        ?>
        </table>
    </div>
    <div class="card">
        <div class="sect-title">Structura cheltuielilor</div>
        <canvas id="chartPie" style="max-height:280px"></canvas>
    </div>
</div>

<!-- GRAFICE -->
<div id="sec-grafice" style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;scroll-margin-top:90px">
    <div class="card">
        <div class="sect-title">Venituri & Profit lunar</div>
        <canvas id="chartProfitLunar" style="max-height:220px"></canvas>
    </div>
    <div class="card">
        <div class="sect-title">Top camioane (profit)</div>
        <canvas id="chartTopCamioane" style="max-height:220px"></canvas>
    </div>
    <div class="card">
        <div class="sect-title">Cost combustibil / km (lunar)</div>
        <canvas id="chartCostFuel" style="max-height:200px"></canvas>
    </div>
    <div class="card">
        <div class="sect-title">Salarii + Cheltuieli admin (lunar)</div>
        <canvas id="chartStack" style="max-height:200px"></canvas>
    </div>
</div>

<!-- DETALII TABELE -->
<div id="sec-detalii" style="display:flex;flex-direction:column;gap:10px;scroll-margin-top:90px">

<?php function dtable($id,$title,$badge=''){
    echo "<details class='card' style='padding:0'>";
    echo "<summary style='padding:14px 20px;font-weight:600;font-size:.88rem;color:#374151;display:flex;justify-content:space-between'>";
    echo "<span>$title</span>";
    if($badge) echo "<span style='font-size:.75rem;font-weight:400;color:#6b7280'>$badge</span>";
    echo "</summary><div style='overflow-x:auto;padding-bottom:4px'>";
}
function etable(){ echo "</div></details>"; }
?>

<?php dtable('c','Curse (cu încasare)', $nr_curse.' curse · '.number_format($km_curse,0).' km · '.number_format($venituri,2).' lei'); ?>
<table><thead><tr><th>Data</th><th>Camion</th><th style="text-align:right">Km</th><th style="text-align:right">Încasare</th><th style="text-align:right">Chelt.supl.</th><th style="text-align:right">Profit op.</th><th></th></tr></thead><tbody>
<?php if(!$curseDet): echo "<tr><td colspan='7' style='color:#9ca3af;padding:16px'>Nu există curse cu încasare în perioada selectată.</td></tr>";
else: foreach($curseDet as $c2): ?>
<tr>
    <td><?= $c2['data'] ?></td><td><?= htmlspecialchars($c2['camion']??'-') ?></td>
    <td style="text-align:right"><?= number_format((float)$c2['km'],0) ?></td>
    <td style="text-align:right"><?= number_format((float)$c2['inc_calc'],2) ?> lei</td>
    <td style="text-align:right"><?= number_format((float)$c2['cheltuieli_suplimentare'],2) ?></td>
    <td style="text-align:right;font-weight:600;color:<?= $c2['profit_op']>=0?'#059669':'#dc2626' ?>"><?= number_format((float)$c2['profit_op'],2) ?> lei</td>
    <td><a href="/flotatrans/modules/Curse/view.php?id=<?= $c2['id'] ?>" style="color:#2563eb;font-size:.75rem" target="_blank">View</a></td>
</tr>
<?php endforeach; endif; ?>
</tbody></table>
<?php etable(); ?>

<?php dtable('al','Segmente consum combustibil', count($segmente_alimentari).' segmente'); ?>
<table><thead><tr><th>Camion</th><th>De la</th><th>Până la</th><th style="text-align:right">Km</th><th style="text-align:right">Litri</th><th style="text-align:right">Consum</th></tr></thead><tbody>
<?php if(!$segmente_alimentari): echo "<tr><td colspan='6' style='color:#9ca3af;padding:16px'>Nu există suficiente alimentări pentru segmente în perioadă.</td></tr>";
else: $sh=0; foreach($segmente_alimentari as $seg): if(++$sh>300)break; ?>
<tr>
    <td><?= htmlspecialchars($seg['camion']) ?></td>
    <td style="color:#9ca3af"><?= $seg['de_la'] ?></td><td><?= $seg['pana_la'] ?></td>
    <td style="text-align:right"><?= number_format($seg['km'],0) ?></td>
    <td style="text-align:right"><?= number_format($seg['litri'],2) ?> L</td>
    <td style="text-align:right;font-weight:600;color:<?= $seg['consum']>40?'#dc2626':($seg['consum']>33?'#d97706':'#059669') ?>"><?= $seg['consum'] ?> L/100km</td>
</tr>
<?php endforeach; endif; ?>
</tbody></table>
<?php etable(); ?>

<?php dtable('sal','Salarii (prorata pe zile la perioade parțiale)', number_format($total_salarii,2).' lei'); ?>
<table><thead><tr><th>Luna</th><th>Angajat</th><th>Tip</th><th style="text-align:right">Sal.total</th><th style="text-align:right">Sal.net</th><th style="text-align:right">Diurnă</th><th style="text-align:right">Avans</th><th style="text-align:right">Total plătit</th></tr></thead><tbody>
<?php if(!$salariiDet): echo "<tr><td colspan='8' style='color:#9ca3af;padding:16px'>Nu există salarii în perioadă.</td></tr>";
else: foreach($salariiDet as $s2): ?>
<tr>
    <td><?= htmlspecialchars(substr((string)$s2['luna'],0,7)) ?></td>
    <td style="font-weight:500"><?= htmlspecialchars($s2['angajat_nume']) ?></td>
    <td style="color:#6b7280;font-size:.75rem"><?= $s2['tip'] ?></td>
    <td style="text-align:right"><?= number_format((float)($s2['salariu_brut']??0),2) ?></td>
    <td style="text-align:right"><?= number_format((float)($s2['sporuri']??0),2) ?></td>
    <td style="text-align:right"><?= number_format((float)($s2['salariu_net']??0),2) ?></td>
    <td style="text-align:right"><?= number_format((float)($s2['avans']??0),2) ?></td>
    <td style="text-align:right;font-weight:700;color:#2563eb"><?= number_format((float)($s2['total']??0),2) ?> lei</td>
</tr>
<?php endforeach; endif; ?>
</tbody></table>
<?php etable(); ?>

<?php dtable('adm','Cheltuieli administrative', number_format($total_admin,2).' lei'); ?>
<table><thead><tr><th>Data</th><th>Categorie</th><th>Descriere</th><th style="text-align:right">Valoare</th></tr></thead><tbody>
<?php if(!$adminDet): echo "<tr><td colspan='4' style='color:#9ca3af;padding:16px'>—</td></tr>";
else: foreach($adminDet as $a2): ?>
<tr><td><?= $a2['data_cheltuiala'] ?></td><td><?= htmlspecialchars($a2['categorie']??'-') ?></td><td style="color:#6b7280"><?= htmlspecialchars($a2['descriere']??'-') ?></td><td style="text-align:right;font-weight:600"><?= number_format((float)$a2['valoare'],2) ?> lei</td></tr>
<?php endforeach; endif; ?>
</tbody></table>
<?php etable(); ?>

<?php dtable('fct','Facturi', number_format($total_facturi,2).' lei'); ?>
<table><thead><tr><th>Data</th><th>Nume</th><th>Categorie</th><th style="text-align:right">Total fără TVA</th><th style="text-align:right">Total cu TVA</th></tr></thead><tbody>
<?php if(!$facturiDet): echo "<tr><td colspan='5' style='color:#9ca3af;padding:16px'>—</td></tr>";
else: foreach($facturiDet as $f2): ?>
<tr><td><?= $f2['data_factura'] ?></td><td><?= htmlspecialchars($f2['nume']??'-') ?></td><td style="color:#6b7280"><?= htmlspecialchars($f2['cat']??'-') ?></td><td style="text-align:right"><?= number_format((float)($f2['total']??0),2) ?></td><td style="text-align:right;font-weight:600"><?= number_format((float)($f2['total_cu_tva']??$f2['total']??0),2) ?> lei</td></tr>
<?php endforeach; endif; ?>
</tbody></table>
<?php etable(); ?>

<?php dtable('ment','Mentenanță (amortizat)', number_format($cost_mentenanta,2).' lei'); ?>
<table><thead><tr><th>Data</th><th>Vehicul</th><th>Amortizare până la</th><th style="text-align:right">Cost total</th><th style="text-align:right">Amortizat</th><th></th></tr></thead><tbody>
<?php if(!$mentDet): echo "<tr><td colspan='6' style='color:#9ca3af;padding:16px'>—</td></tr>";
else: foreach($mentDet as $m2): ?>
<tr><td><?= $m2['data'] ?></td><td><?= htmlspecialchars($m2['masina_nr']??'-') ?></td><td style="color:#6b7280"><?= $m2['data_amortizare']??'punctual' ?></td><td style="text-align:right"><?= number_format((float)$m2['cost_total'],2) ?> lei</td><td style="text-align:right;font-weight:600"><?= number_format((float)$m2['amortizat'],2) ?> lei</td><td><a href="/flotatrans/Mentenanta/view_fisa?id=<?= $m2['id'] ?>" style="color:#2563eb;font-size:.75rem" target="_blank">View</a></td></tr>
<?php endforeach; endif; ?>
</tbody></table>
<?php etable(); ?>

<?php dtable('doc','Documente (amortizat)', number_format($cost_doc_total,2).' lei'); ?>
<table><thead><tr><th>Tip</th><th>Vehicul</th><th>Început</th><th>Expirare</th><th style="text-align:right">Valoare</th><th style="text-align:right">Amortizat</th></tr></thead><tbody>
<?php if(!$docsDet): echo "<tr><td colspan='6' style='color:#9ca3af;padding:16px'>—</td></tr>";
else: $sh=0; foreach($docsDet as $d2): if(++$sh>300)break; $veh=$d2['masina_nr']?:($d2['remorca_nr']??'-'); ?>
<tr><td style="font-size:.72rem;font-weight:600;text-transform:uppercase;color:#64748b"><?= $d2['tip']??'-' ?></td><td><?= htmlspecialchars($veh) ?></td><td><?= $d2['data_inceput'] ?></td><td><?= $d2['data_expirare'] ?></td><td style="text-align:right"><?= number_format((float)$d2['valoare'],2) ?></td><td style="text-align:right;font-weight:600"><?= number_format((float)$d2['amortizat'],2) ?> lei</td></tr>
<?php endforeach; endif; ?>
</tbody></table>
<?php etable(); ?>

<?php dtable('dau','Daune', number_format($daune_total,2).' lei'); ?>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:0">
<div><p style="padding:10px 12px;font-size:.72rem;font-weight:700;color:#64748b;text-transform:uppercase;background:#f8fafc">Daune mașini</p>
<table><thead><tr><th>Data</th><th>Descriere</th><th style="text-align:right">Valoare</th></tr></thead><tbody>
<?php if(!$dauneDet): echo "<tr><td colspan='3' style='color:#9ca3af;padding:16px'>—</td></tr>";
else: foreach($dauneDet as $d2): ?>
<tr><td><?= $d2['data_daunei'] ?></td><td><?= htmlspecialchars($d2['descriere']??'-') ?></td><td style="text-align:right;font-weight:600"><?= number_format((float)($d2['valoare']??0),2) ?></td></tr>
<?php endforeach; endif; ?>
</tbody></table></div>
<div style="border-left:1px solid #f1f5f9"><p style="padding:10px 12px;font-size:.72rem;font-weight:700;color:#64748b;text-transform:uppercase;background:#f8fafc">Daune angajați</p>
<table><thead><tr><th>Data</th><th>Angajat</th><th>Motiv</th><th style="text-align:right">Sumă</th></tr></thead><tbody>
<?php if(!$dauneAngDet): echo "<tr><td colspan='4' style='color:#9ca3af;padding:16px'>—</td></tr>";
else: foreach($dauneAngDet as $d2): ?>
<tr><td><?= $d2['data'] ?></td><td><?= htmlspecialchars($d2['angajat']??'-') ?></td><td><?= htmlspecialchars($d2['motiv']??'-') ?></td><td style="text-align:right;font-weight:600"><?= number_format((float)($d2['suma']??0),2) ?></td></tr>
<?php endforeach; endif; ?>
</tbody></table></div>
</div>
<?php etable(); ?>

</div><!-- /detalii -->

<!-- ═══════════════════════════════════════════════════════
     CALCULATOR CUSTOM PROFIT / RANDAMENT
════════════════════════════════════════════════════════ -->
<div class="card" id="sec-calculator" style="margin-top:28px;border:2px solid #4f46e5;scroll-margin-top:90px">
<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px">
    <div>
        <div style="font-size:1rem;font-weight:800;color:#4f46e5">Calculator profit / randament personalizat</div>
        <div style="font-size:.75rem;color:#6b7280;margin-top:2px">Selectează perioada și modulele incluse în calcul</div>
    </div>
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <label style="font-size:.75rem;font-weight:600;color:#374151">De la</label>
        <input type="date" id="cc_start" value="<?= htmlspecialchars($filter_start) ?>"
               style="border:1px solid #d1d5db;border-radius:6px;padding:5px 8px;font-size:.82rem">
        <label style="font-size:.75rem;font-weight:600;color:#374151">până la</label>
        <input type="date" id="cc_end" value="<?= htmlspecialchars($filter_end) ?>"
               style="border:1px solid #d1d5db;border-radius:6px;padding:5px 8px;font-size:.82rem">
        <label style="display:flex;align-items:center;gap:5px;background:#fff7ed;border:1px solid #fed7aa;border-radius:6px;padding:6px 10px;cursor:pointer;font-size:.8rem;font-weight:600;color:#9a3412">
            <input type="checkbox" id="cc_fara_tva" <?= $show_fara_tva ? 'checked' : '' ?> style="width:14px;height:14px;accent-color:#ea580c">
            Fără TVA
        </label>
        <button onclick="incarcaCustom()" id="cc_btn"
                style="background:#4f46e5;color:white;border:none;padding:9px 22px;border-radius:8px;font-weight:700;font-size:.85rem;cursor:pointer">
            Calculează
        </button>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;margin-bottom:16px">

    <!-- Venituri -->
    <div>
        <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#059669;margin-bottom:8px">Venituri incluse</div>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_curse" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Curse <span id="lbl_curse" style="color:#9ca3af;font-size:.75rem">(<?= number_format($venituri,0,',','.') ?> lei)</span>
        </label>
        <?php if ($incasare_bursa > 0): ?>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_bursa" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Bursă <span id="lbl_bursa" style="color:#9ca3af;font-size:.75rem">(<?= number_format($incasare_bursa,0,',','.') ?> lei)</span>
        </label>
        <?php endif; ?>
    </div>

    <!-- Costuri fixe / tehnice -->
    <div>
        <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#dc2626;margin-bottom:8px">Costuri tehnice</div>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_combustibil" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Combustibil <span id="lbl_combustibil" style="color:#9ca3af;font-size:.75rem">(<?= number_format($cost_alimentari,0,',','.') ?> lei)</span>
        </label>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_adblue" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Adblue <span id="lbl_adblue" style="color:#9ca3af;font-size:.75rem">(<?= number_format($cost_adblue,0,',','.') ?> lei)</span>
        </label>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_frig" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Frig/agregat <span id="lbl_frig" style="color:#9ca3af;font-size:.75rem">(<?= number_format($cost_frig,0,',','.') ?> lei)</span>
        </label>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_mentenanta" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Mentenanță <span id="lbl_mentenanta" style="color:#9ca3af;font-size:.75rem">(<?= number_format($cost_mentenanta,0,',','.') ?> lei)</span>
        </label>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_documente" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Documente <span id="lbl_documente" style="color:#9ca3af;font-size:.75rem">(<?= number_format($cost_doc_total,0,',','.') ?> lei)</span>
        </label>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_chelt_supl" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Chelt. supl. Curse <span id="lbl_curse" style="color:#9ca3af;font-size:.75rem">(<?= number_format($chelt_supl,0,',','.') ?> lei)</span>
        </label>
    </div>

    <!-- Costuri operaționale -->
    <div>
        <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#dc2626;margin-bottom:8px">Costuri operaționale</div>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_salarii" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Salarii <span id="lbl_salarii" style="color:#9ca3af;font-size:.75rem">(<?= number_format($total_salarii,0,',','.') ?> lei)</span>
        </label>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_admin" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Cheltuieli admin <span id="lbl_admin" style="color:#9ca3af;font-size:.75rem">(<?= number_format($total_admin,0,',','.') ?> lei)</span>
        </label>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_facturi" checked style="width:14px;height:14px;accent-color:#4f46e5">
            Facturi <span id="lbl_facturi" style="color:#9ca3af;font-size:.75rem">(<?= number_format($total_facturi,0,',','.') ?> lei)</span>
        </label>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:.83rem">
            <input type="checkbox" id="cc_daune" style="width:14px;height:14px;accent-color:#4f46e5">
            Daune <span id="lbl_daune" style="color:#9ca3af;font-size:.75rem">(<?= number_format($daune_total,0,',','.') ?> lei)</span>
        </label>
    </div>
</div>

<!-- Rezultat calculator -->
<div id="cc_rezultat" style="display:none;margin-top:4px;padding:16px;background:#f5f3ff;border-radius:10px;border:1px solid #c4b5fd">
    <div style="font-size:.72rem;font-weight:600;color:#6b7280;margin-bottom:10px;letter-spacing:.03em">
        Perioada analizată:
        <span id="cc_r_perioada" style="color:#4f46e5;font-weight:700">—</span>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px">
        <div style="text-align:center">
            <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:4px">Venituri selectate</div>
            <div id="cc_r_venituri" style="font-size:1.3rem;font-weight:800;color:#059669">—</div>
        </div>
        <div style="text-align:center">
            <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:4px">Costuri selectate</div>
            <div id="cc_r_costuri" style="font-size:1.3rem;font-weight:800;color:#dc2626">—</div>
        </div>
        <div style="text-align:center">
            <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:4px">Profit</div>
            <div id="cc_r_profit" style="font-size:1.3rem;font-weight:800">—</div>
        </div>
        <div style="text-align:center">
            <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:4px">Marjă profit</div>
            <div id="cc_r_marja" style="font-size:1.3rem;font-weight:800">—</div>
        </div>
        <div style="text-align:center">
            <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:4px">Profit / km</div>
            <div id="cc_r_km" style="font-size:1.3rem;font-weight:800">—</div>
        </div>
        <div style="text-align:center">
            <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:4px">Costuri / km</div>
            <div id="cc_r_costuri_km" style="font-size:1.3rem;font-weight:800">—</div>
        </div>
    </div>
    <div id="cc_r_detaliu" style="margin-top:12px;font-size:.75rem;color:#6b7280;display:flex;flex-wrap:wrap;gap:6px"></div>
    <div style="margin-top:12px;text-align:right">
        <button onclick="toggleDetaliat()" id="cc_btn_detaliat"
                style="background:transparent;border:1px solid #a5b4fc;color:#4f46e5;padding:5px 14px;border-radius:6px;font-size:.75rem;font-weight:600;cursor:pointer">
            ▼ Afișează detaliat
        </button>
    </div>
    <div id="cc_detaliat" style="display:none;margin-top:12px;border-top:1px solid #e0e7ff;padding-top:12px">
        <table style="width:100%;border-collapse:collapse;font-size:.78rem">
            <thead>
                <tr style="background:#ede9fe">
                    <th style="text-align:left;padding:5px 10px;color:#4f46e5">Categorie</th>
                    <th style="text-align:right;padding:5px 10px;color:#4f46e5">Valoare</th>
                    <th style="text-align:center;padding:5px 10px;color:#4f46e5">Inclus</th>
                    <th style="text-align:center;padding:5px 10px;color:#4f46e5">Înregistrări</th>
                </tr>
            </thead>
            <tbody id="cc_detaliat_body"></tbody>
        </table>
    </div>
</div>
</div><!-- /sec-calculator -->

</div><!-- /dash-main -->
</div><!-- /dash-layout -->

</div><!-- /container -->

<script>
const C = ['#3b82f6','#10b981','#f59e0b','#ef4444','#8b5cf6','#06b6d4','#f97316','#6366f1','#14b8a6'];

new Chart(document.getElementById('chartProfitLunar'),{type:'line',data:{labels:<?=json_encode($luni_labels)?>,datasets:[{label:'Venituri',data:<?=json_encode($luni_venituri)?>,borderColor:'#10b981',backgroundColor:'rgba(16,185,129,.1)',tension:.3,fill:true},{label:'Profit estimat',data:<?=json_encode($luni_profit)?>,borderColor:'#3b82f6',backgroundColor:'rgba(59,130,246,.07)',tension:.3,fill:true}]},options:{responsive:true,plugins:{legend:{position:'bottom',labels:{boxWidth:12,font:{size:11}}}},scales:{y:{beginAtZero:false,ticks:{font:{size:11}}},x:{ticks:{font:{size:11}}}}}});

new Chart(document.getElementById('chartTopCamioane'),{type:'bar',data:{labels:<?=json_encode($top_labels)?>,datasets:[{label:'Profit (lei)',data:<?=json_encode($top_vals)?>,backgroundColor:C}]},options:{indexAxis:'y',responsive:true,plugins:{legend:{display:false}},scales:{x:{beginAtZero:true,ticks:{font:{size:11}}},y:{ticks:{font:{size:11}}}}}});

new Chart(document.getElementById('chartPie'),{type:'doughnut',data:{labels:<?=json_encode($pie_labels)?>,datasets:[{data:<?=json_encode($pie_values)?>,backgroundColor:C}]},options:{responsive:true,plugins:{legend:{position:'right',labels:{boxWidth:12,font:{size:11},filter:function(item){return item.parsed>0;}}}}}});

new Chart(document.getElementById('chartCostFuel'),{type:'bar',data:{labels:<?=json_encode($luni_cost_km)?>,datasets:[{label:'lei/km',data:<?=json_encode($cost_km_vals)?>,backgroundColor:'#f59e0b'}]},options:{responsive:true,scales:{y:{beginAtZero:true,ticks:{font:{size:11}}},x:{ticks:{font:{size:11}}}},plugins:{legend:{display:false}}}});

// Calculator custom — încarcă date prin AJAX pentru perioada aleasă
let ccData = {
    venituri:  { curse: <?= $venituri ?>, bursa: <?= $incasare_bursa ?> },
    costuri:   {
        combustibil: <?= $cost_alimentari ?>, adblue: <?= $cost_adblue ?>,
        frig: <?= $cost_frig ?>, mentenanta: <?= $cost_mentenanta ?>,
        documente: <?= $cost_doc_total ?>, chelt_supl: <?= $chelt_supl ?>,
        salarii: <?= $total_salarii ?>, admin: <?= $total_admin ?>,
        facturi: <?= $total_facturi ?>, daune: <?= $daune_total ?>
    },
    km_total:  <?= $km_curse + $km_bursa ?>,
    start: '<?= $filter_start ?>',
    end:   '<?= $filter_end ?>'
};

function fmt(n) { return n.toLocaleString('ro-RO', {minimumFractionDigits:0,maximumFractionDigits:0}) + ' lei'; }
function fmtPct(n) { return (n >= 0 ? '+' : '') + n.toFixed(1) + '%'; }
function fmtKm(n) { return n.toFixed(3) + ' lei/km'; }
function fmtDate(s) {
    if (!s) return s;
    const [y,m,d] = s.split('-');
    return d + '.' + m + '.' + y;
}

function calculeazaCustom() {
    const v = (document.getElementById('cc_curse')?.checked ? ccData.venituri.curse : 0)
            + (document.getElementById('cc_bursa')?.checked ? ccData.venituri.bursa : 0);

    const costMap = {
        combustibil:'cc_combustibil', adblue:'cc_adblue', frig:'cc_frig',
        mentenanta:'cc_mentenanta', documente:'cc_documente', chelt_supl:'cc_chelt_supl',
        salarii:'cc_salarii', admin:'cc_admin', facturi:'cc_facturi', daune:'cc_daune'
    };
    const labMap = {
        combustibil:'Combustibil', adblue:'Adblue', frig:'Frig/agregat',
        mentenanta:'Mentenanță', documente:'Documente', chelt_supl:'Chelt.supl.',
        salarii:'Salarii', admin:'Admin', facturi:'Facturi', daune:'Daune'
    };

    let c = 0;
    const detalii = [];
    for (const [key, elId] of Object.entries(costMap)) {
        const el = document.getElementById(elId);
        if (el?.checked) {
            const val = ccData.costuri[key] || 0;
            c += val;
            if (val > 0) detalii.push(`<span style="background:#f1f5f9;padding:2px 8px;border-radius:6px">${labMap[key]}: ${fmt(val)}</span>`);
        }
    }

    const profit = v - c;
    const marja  = v > 0 ? (profit / v) * 100 : 0;
    const km     = ccData.km_total;

    const pEl = document.getElementById('cc_r_profit');
    const mEl = document.getElementById('cc_r_marja');
    document.getElementById('cc_r_venituri').textContent = fmt(v);
    document.getElementById('cc_r_costuri').textContent  = fmt(c);
    pEl.textContent = fmt(profit); pEl.style.color = profit >= 0 ? '#059669' : '#dc2626';
    mEl.textContent = v > 0 ? fmtPct(marja) : '—'; mEl.style.color = marja >= 0 ? '#059669' : '#dc2626';
    document.getElementById('cc_r_km').textContent         = km > 0 ? (profit >= 0 ? '+' : '') + (profit/km).toFixed(3) + ' lei/km' : '—';
    document.getElementById('cc_r_costuri_km').textContent = km > 0 ? fmtKm(c/km) : '—';
    document.getElementById('cc_r_km').style.color         = profit >= 0 ? '#059669' : '#dc2626';
    document.getElementById('cc_r_detaliu').innerHTML      = detalii.join(' ');
    document.getElementById('cc_r_perioada').textContent   = fmtDate(ccData.start) + ' — ' + fmtDate(ccData.end);
    document.getElementById('cc_rezultat').style.display   = 'block';
}

async function incarcaCustom() {
    const start = document.getElementById('cc_start').value;
    const end   = document.getElementById('cc_end').value;
    const faraTva = document.getElementById('cc_fara_tva').checked ? 1 : 0;
    if (!start || !end) return;

    const btn = document.getElementById('cc_btn');
    btn.textContent = 'Se încarcă...'; btn.disabled = true;

    try {
        const resp = await fetch(`/flotatrans/modules/Dashboard/calc_api.php?start=${start}&end=${end}&fara_tva=${faraTva}`);
        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        const d = await resp.json();
        ccData = {
            venituri:  { curse: d.venituri, bursa: d.incasare_bursa },
            costuri:   {
                combustibil: d.cost_alimentari, adblue: d.cost_adblue,
                frig: d.cost_frig, mentenanta: d.cost_mentenanta,
                documente: d.cost_doc_total, chelt_supl: d.chelt_supl,
                salarii: d.total_salarii, admin: d.total_admin,
                facturi: d.total_facturi, daune: d.daune_total
            },
            km_total: d.km_total,
            start: d.start,
            end:   d.end
        };
        // Actualizează labels cu noile valori
        ccData.detalii = d.detalii || {};
        const labUpdate = {
            lbl_curse: d.venituri, lbl_bursa: d.incasare_bursa,
            lbl_combustibil: d.cost_alimentari, lbl_adblue: d.cost_adblue,
            lbl_frig: d.cost_frig, lbl_mentenanta: d.cost_mentenanta,
            lbl_documente: d.cost_doc_total, lbl_chelt_supl: d.chelt_supl,
            lbl_salarii: d.total_salarii, lbl_admin: d.total_admin,
            lbl_facturi: d.total_facturi, lbl_daune: d.daune_total
        };
        for (const [id, val] of Object.entries(labUpdate)) {
            const el = document.getElementById(id);
            if (el) el.textContent = '(' + Math.round(val).toLocaleString('ro-RO') + ' lei)';
        }
        calculeazaCustom();
    } catch(e) {
        alert('Eroare la încărcarea datelor: ' + e.message);
    } finally {
        btn.textContent = 'Calculează'; btn.disabled = false;
    }
}

// Detaliat breakdown
const detailCols = {
    curse:      {cols:['Data','Client','Camion','De la','Până la','Valoare'],     fields:['data','client','camion','loc_incarcare','loc_descarcare','venituri'],  money:'venituri'},
    bursa:      {cols:['Data','De la','Până la','Camion','Incasare'],             fields:['data','loc_incarcare','loc_descarcare','camion','incasare'],           money:'incasare'},
    combustibil:{cols:['Data','Mașina','Litri','Preț/L','Total'],                 fields:['data','masina','litri','pret_litru','total'],                          money:'total'},
    adblue:     {cols:['Data','Mașina','Litri','Preț/L','Total'],                 fields:['data','masina','litri','pret_litru','total'],                          money:'total'},
    frig:       {cols:['Data','Remorcă','Cant.','Preț','Total'],                  fields:['data','remorca','cantitate','pret','total'],                           money:'total'},
    mentenanta: {cols:['Data','Mașina','Descriere','Cost total','Amortizat','Perioadă amortizare'], fields:['data','masina','descriere','cost_total','amortizat','amortizare'], money:'amortizat'},
    documente:  {cols:['Tip','Vehicul','Valoare','Perioadă','Amortizat/perioadă'],fields:['tip','vehicul','valoare','perioada','amortizat'],                      money:'amortizat'},
    salarii:    {cols:['Luna','Angajat','Salariu brut'],                          fields:['luna','angajat','brut'],                                               money:'brut'},
    admin:      {cols:['Data','Descriere','Valoare'],                             fields:['data','descriere','valoare'],                                          money:'valoare'},
    facturi:    {cols:['Data','Denumire','Total'],                                fields:['data','nume','total'],                                                 money:'total'},
    daune:      {cols:['Data','Tip','Descriere','Sumă'],                          fields:['data','tip','descriere','suma'],                                       money:'suma'},
};

function toggleSubDet(key) {
    const el  = document.getElementById('subdet_' + key);
    const btn = document.getElementById('sudbtn_' + key);
    if (!el) return;
    const show = el.style.display === 'none';
    el.style.display = show ? 'block' : 'none';
    if (btn) btn.textContent = show ? '▲ Ascunde' : '▼ Înregistrări';
}

function buildSubTable(key) {
    const recs = (ccData.detalii || {})[key];
    if (!recs || recs.length === 0) return '<em style="color:#9ca3af;font-size:.75rem">Nicio înregistrare</em>';
    const cfg = detailCols[key];
    if (!cfg) return '';
    let h = '<table style="width:100%;border-collapse:collapse;font-size:.75rem;margin-top:6px"><thead><tr style="background:#f1f5f9">';
    cfg.cols.forEach(c => { h += `<th style="padding:3px 8px;text-align:left;font-weight:600;white-space:nowrap">${c}</th>`; });
    h += '</tr></thead><tbody>';
    recs.forEach(r => {
        h += '<tr style="border-bottom:1px solid #f0f0f0;hover:background:#fafafa">';
        cfg.fields.forEach(f => {
            const v = r[f] ?? '—';
            const isMoney = f === cfg.money;
            const isNum = typeof v === 'number';
            let display = v;
            if (isMoney && isNum) display = Math.round(v).toLocaleString('ro-RO') + ' lei';
            else if (isNum && Number.isFinite(v)) display = v % 1 === 0 ? v.toLocaleString('ro-RO') : v.toFixed(2);
            else if (v === null || v === '' || v === undefined) display = '—';
            h += `<td style="padding:3px 8px;${isMoney?'text-align:right;font-weight:700;color:#dc2626':''}">${display}</td>`;
        });
        h += '</tr>';
    });
    h += '</tbody></table>';
    return h;
}

function toggleDetaliat() {
    const el  = document.getElementById('cc_detaliat');
    const btn = document.getElementById('cc_btn_detaliat');
    const viz = el.style.display === 'none';
    if (viz) renderDetaliat();
    el.style.display = viz ? 'block' : 'none';
    btn.textContent  = viz ? '▲ Ascunde detalii' : '▼ Afișează detaliat';
}

function renderDetaliat() {
    const rows = [
        { label:'Venituri curse',     val:ccData.venituri.curse,       id:'cc_curse',       cat:'venit',   key:'curse' },
        { label:'Venituri bursă',     val:ccData.venituri.bursa,       id:'cc_bursa',       cat:'venit',   key:'bursa' },
        { label:'Combustibil',        val:ccData.costuri.combustibil,  id:'cc_combustibil', cat:'cost',    key:'combustibil' },
        { label:'Adblue',             val:ccData.costuri.adblue,       id:'cc_adblue',      cat:'cost',    key:'adblue' },
        { label:'Frig / agregat',     val:ccData.costuri.frig,         id:'cc_frig',        cat:'cost',    key:'frig' },
        { label:'Mentenanță',         val:ccData.costuri.mentenanta,   id:'cc_mentenanta',  cat:'cost',    key:'mentenanta' },
        { label:'Documente',          val:ccData.costuri.documente,    id:'cc_documente',   cat:'cost',    key:'documente' },
        { label:'Chelt. supl. curse', val:ccData.costuri.chelt_supl,   id:'cc_chelt_supl',  cat:'cost',    key:null },
        { label:'Salarii',            val:ccData.costuri.salarii,      id:'cc_salarii',     cat:'cost',    key:'salarii' },
        { label:'Cheltuieli admin',   val:ccData.costuri.admin,        id:'cc_admin',       cat:'cost',    key:'admin' },
        { label:'Facturi',            val:ccData.costuri.facturi,      id:'cc_facturi',     cat:'cost',    key:'facturi' },
        { label:'Daune',              val:ccData.costuri.daune,        id:'cc_daune',       cat:'cost',    key:'daune' },
        { label:'KM total',           val:ccData.km_total,             id:null,             cat:'info',    key:null },
    ];

    const tbody = document.getElementById('cc_detaliat_body');
    tbody.innerHTML = '';
    rows.forEach(r => {
        const checked  = r.id ? (document.getElementById(r.id)?.checked ?? false) : true;
        const color    = r.cat === 'venit' ? '#059669' : r.cat === 'cost' ? '#dc2626' : '#374151';
        const valStr   = r.cat === 'info'
            ? Math.round(r.val).toLocaleString('ro-RO') + ' km'
            : Math.round(r.val).toLocaleString('ro-RO') + ' lei';
        const rowBg    = checked ? '#fafafa' : '#f9f9f9';
        const opacity  = (r.val === 0) ? '0.4' : '1';
        const recs     = r.key ? (ccData.detalii || {})[r.key] : null;
        const recCount = recs ? recs.length : 0;
        const hasRecs  = recCount > 0;

        tbody.insertAdjacentHTML('beforeend', `
            <tr style="background:${rowBg};opacity:${opacity};border-bottom:1px solid #f0f0f0">
                <td style="padding:5px 10px;color:#374151">${r.label}</td>
                <td style="padding:5px 10px;text-align:right;font-weight:700;color:${color}">${valStr}</td>
                <td style="padding:5px 10px;text-align:center">
                    ${r.id === null ? '—' : checked ? '<span style="color:#059669;font-weight:700">✓</span>' : '<span style="color:#9ca3af">✗</span>'}
                </td>
                <td style="padding:5px 10px;text-align:center">
                    ${hasRecs ? `<button id="sudbtn_${r.key}" onclick="toggleSubDet('${r.key}')" style="font-size:.7rem;padding:2px 8px;border:1px solid #e5e7eb;border-radius:4px;background:#fff;cursor:pointer;white-space:nowrap">▼ ${recCount} înreg.</button>` : '<span style="color:#d1d5db;font-size:.75rem">—</span>'}
                </td>
            </tr>
            ${hasRecs ? `<tr id="subdet_${r.key}" style="display:none;background:#f8fafc"><td colspan="4" style="padding:4px 20px 12px 30px">${buildSubTable(r.key)}</td></tr>` : ''}
        `);
    });
}
// La load: calculează pentru perioada curentă a dashboardului
document.addEventListener('DOMContentLoaded', calculeazaCustom);

new Chart(document.getElementById('chartStack'),{type:'bar',data:{labels:<?=json_encode($luni_chelt_all)?>,datasets:[{label:'Salarii',data:<?=json_encode($stack_sal)?>,backgroundColor:'#6366f1'},{label:'Admin',data:<?=json_encode($stack_adm)?>,backgroundColor:'#f97316'}]},options:{responsive:true,scales:{x:{stacked:true,ticks:{font:{size:11}}},y:{stacked:true,beginAtZero:true,ticks:{font:{size:11}}}},plugins:{legend:{position:'bottom',labels:{boxWidth:12,font:{size:11}}}}}});

// Sidebar: scroll lin la secțiune + evidențiere link activ în funcție de scroll
(function () {
    const links = Array.from(document.querySelectorAll('.dash-sidebar a[data-sec]'));
    if (!links.length) return;
    const sections = links
        .map(a => document.getElementById(a.dataset.sec))
        .filter(Boolean);

    function setActive(id) {
        links.forEach(a => a.classList.toggle('active', a.dataset.sec === id));
    }

    if ('IntersectionObserver' in window) {
        const obs = new IntersectionObserver((entries) => {
            entries.forEach(e => { if (e.isIntersecting) setActive(e.target.id); });
        }, { rootMargin: '-100px 0px -70% 0px', threshold: 0 });
        sections.forEach(s => obs.observe(s));
    }

    links.forEach(a => a.addEventListener('click', () => setActive(a.dataset.sec)));
})();
</script>
</body>
</html>
