<?php
/**
 * Dashboard lib.php — versiune actualizată
 * Acoperă TOATE modulele: Curse, Bursă, Alimentări, Adblue, Salarii,
 * Cheltuieli Admin, Facturi, Mentenanță, Documente, Daune, Remorci alimentări
 */

/* ─── DATE HELPERS ─────────────────────────────────────────── */

function dash_is_valid_date(?string $s): bool {
    if (!$s) return false;
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s;
}

function dash_norm_date(?string $s, string $default): string {
    return dash_is_valid_date($s) ? $s : $default;
}

function dash_month(string $dateYmd): string {
    return substr($dateYmd, 0, 7);
}

function dash_in_clause(string $field, array $ids, string $prefix = ' AND '): string {
    if (!$ids) return '';
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) return '';
    return $prefix . $field . ' IN (' . implode(',', $ids) . ')';
}

function dash_calc_amortizare(string $from, string $to, float $value, string $filterStart, string $filterEnd): float {
    if (function_exists('calculeaza_amortizare')) {
        return (float)calculeaza_amortizare($from, $to, $value, $filterStart, $filterEnd);
    }
    if (!dash_is_valid_date($from) || !dash_is_valid_date($to) || $value <= 0) return 0.0;
    $fromTs = strtotime($from);
    $toTs   = strtotime($to);
    $fsTs   = strtotime($filterStart);
    $feTs   = strtotime($filterEnd);
    if ($toTs < $fromTs) return 0.0;
    $start = max($fromTs, $fsTs);
    $end   = min($toTs, $feTs);
    if ($end < $start) return 0.0;
    $totalDays = (int)floor(($toTs - $fromTs) / 86400) + 1;
    $overDays  = (int)floor(($end - $start) / 86400) + 1;
    if ($totalDays <= 0 || $overDays <= 0) return 0.0;
    return ($value * ($overDays / $totalDays));
}

/**
 * Fracțiunea dintr-o lună (YYYY-MM) acoperită de perioada de filtrare.
 * Ex: luna iulie, filtru 1-7 iulie → 7/31. Folosit la proratarea salariilor.
 */
function dash_luna_fractiune(string $lunaYm, string $filterStart, string $filterEnd): float {
    $mStart = $lunaYm . '-01';
    $mTs = strtotime($mStart);
    if ($mTs === false) return 0.0;
    $mEnd = date('Y-m-t', $mTs);
    $start = max($mStart, $filterStart);
    $end   = min($mEnd, $filterEnd);
    if ($end < $start) return 0.0;
    $overlap = (int)floor((strtotime($end) - strtotime($start)) / 86400) + 1;
    $total   = (int)date('t', $mTs);
    return $total > 0 ? min(1.0, $overlap / $total) : 0.0;
}

function dash_sql_incasare_totala_expr(): string {
    return "COALESCE(incasare_totala,
        CASE
            WHEN discount_tip='fix' THEN GREATEST(IFNULL(incasare,0) - IFNULL(discount_valoare,0), 0)
            WHEN discount_tip='procent' THEN GREATEST(IFNULL(incasare,0) - (IFNULL(incasare,0) * IFNULL(discount_valoare,0) / 100), 0)
            ELSE IFNULL(incasare,0)
        END
    )";
}

/* ─── CONSUM CORECT ÎNTRE ALIMENTĂRI ───────────────────────────
 *
 * Formula CORECTĂ (identică cu modules/Alimentari/functions.php):
 *   segment[N] = { km: km_bord[N] - km_bord[N-1], litri: litri[N-1] }
 *   adică litrii alimentați la alimentarea ANTERIOARĂ au fost consumați
 *   pe distanța până la alimentarea CURENTĂ.
 *
 * Segmentul se atribuie datei alimentării CURENTE (end of segment).
 * ───────────────────────────────────────────────────────────── */
function dash_consum_intre_alimentari(mysqli $conn, array $masinaIds, string $start, string $end): array {
    $whereMasini = dash_in_clause('a.masina_id', $masinaIds);

    $sql = "
        SELECT a.masina_id, a.data_alimentare, a.litri, a.km_bord, m.numar_inmatriculare
        FROM alimentari_carburant a
        LEFT JOIN masini m ON m.id = a.masina_id
        WHERE a.data_alimentare <= '" . $conn->real_escape_string($end) . "'
        $whereMasini
        ORDER BY a.masina_id ASC, a.data_alimentare ASC, a.km_bord ASC, a.id ASC
    ";

    $res = $conn->query($sql);
    if (!$res) return ['consum' => 0.0, 'km' => 0.0, 'litri' => 0.0, 'segmente' => []];

    $prev    = []; // masina_id => ['km_bord'=>, 'litri'=>, 'date'=>, 'nr'=>]
    $kmSum   = 0.0;
    $litriSum= 0.0;
    $segments= [];

    while ($r = $res->fetch_assoc()) {
        $mid    = (int)$r['masina_id'];
        $d      = $r['data_alimentare'];
        $litri  = (float)($r['litri']   ?? 0);
        $kmBord = (float)($r['km_bord'] ?? 0);
        $nr     = $r['numar_inmatriculare'] ?? '';

        if (!isset($prev[$mid])) {
            $prev[$mid] = ['km_bord' => $kmBord, 'litri' => $litri, 'date' => $d, 'nr' => $nr];
            continue;
        }

        $kmPrev    = (float)$prev[$mid]['km_bord'];
        $litriPrev = (float)$prev[$mid]['litri'];   // ← litrii alimentați ANTERIOR
        $dPrev     = $prev[$mid]['date'];

        $kmDiff = $kmBord - $kmPrev;

        // actualizăm prev înainte să decidem dacă includem segmentul
        $prev[$mid] = ['km_bord' => $kmBord, 'litri' => $litri, 'date' => $d, 'nr' => $nr];

        if ($kmDiff <= 0 || $litriPrev <= 0) continue;

        // segmentul se atribuie datei alimentării CURENTE
        if ($d < $start || $d > $end) continue;

        $kmSum    += $kmDiff;
        $litriSum += $litriPrev;

        $segments[] = [
            'masina_id' => $mid,
            'camion'    => $nr,
            'de_la'     => $dPrev,
            'pana_la'   => $d,
            'km'        => $kmDiff,
            'litri'     => $litriPrev,
            'consum'    => round(($litriPrev / $kmDiff) * 100, 2),
        ];
    }

    $consum = ($kmSum > 0 && $litriSum > 0) ? round(($litriSum / $kmSum) * 100, 2) : 0.0;

    return ['consum' => $consum, 'km' => $kmSum, 'litri' => $litriSum, 'segmente' => $segments];
}

/* ─── PDF ESCAPE ─────────────────────────────────────────────── */
function dash_pdf_escape(string $s): string {
    $s = str_replace('\\', '\\\\', $s);
    $s = str_replace('(', '\\(', $s);
    $s = str_replace(')', '\\)', $s);
    $s = str_replace("\r", '', $s);
    $s = str_replace("\n", ' ', $s);
    return $s;
}
