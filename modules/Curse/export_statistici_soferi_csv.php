<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$role = $_SESSION['user']['role'] ?? '';
$isAdmin     = ($role === 'admin');
$isSecretara = ($role === 'secretara');
if (!$isAdmin && !$isSecretara) die("Acces interzis.");

$data_start = $_GET['data_start'] ?? '';
$data_end   = $_GET['data_end']   ?? '';
$sofer_id   = $_GET['sofer_id']   ?? 'all';
$tip_cursa  = $_GET['tip_cursa']  ?? 'all';
$doar_ture  = isset($_GET['doar_ture'])  ? 1 : 0;
$doar_retur = isset($_GET['doar_retur']) ? 1 : 0;

$conditions = [];
if ($data_start !== '') $conditions[] = "c.data >= '" . $conn->real_escape_string($data_start) . "'";
if ($data_end   !== '') $conditions[] = "c.data <= '" . $conn->real_escape_string($data_end) . "'";
if ($sofer_id !== '' && $sofer_id !== 'all') $conditions[] = "c.sofer_id = " . (int)$sofer_id;
if ($tip_cursa !== '' && $tip_cursa !== 'all') $conditions[] = "c.tip_cursa = '" . $conn->real_escape_string($tip_cursa) . "'";
if ($doar_ture)  $conditions[] = "c.tura_noua = 1";
if ($doar_retur) $conditions[] = "c.retur_ambalaje = 1";
$whereSql = $conditions ? "WHERE " . implode(" AND ", $conditions) : "";

$sql = "
    SELECT
        a.id   AS sofer_id,
        a.nume AS sofer_nume,
        COUNT(c.id)                                            AS total_curse,
        SUM(CASE WHEN c.tura_noua = 1 THEN 1 ELSE 0 END)      AS nr_ture,
        SUM(CASE WHEN c.retur_ambalaje = 1 THEN 1 ELSE 0 END) AS retur_da,
        SUM(CASE WHEN c.retur_ambalaje = 0 THEN 1 ELSE 0 END) AS retur_nu,
        COALESCE(SUM(c.km), 0)          AS total_km,
        COALESCE(SUM(c.km_brasov), 0)   AS km_brasov,
        COALESCE(SUM(c.km_grila), 0)    AS km_grila,
        COALESCE(SUM(c.km_gps), 0)      AS total_km_gps,
        COALESCE(SUM(c.consum_litri), 0) AS total_consum_l,
        AVG(NULLIF(c.consum_procent, 0)) AS medie_consum_procent
    FROM curse c
    LEFT JOIN angajati a ON c.sofer_id = a.id
    {$whereSql}
    GROUP BY a.id, a.nume
    ORDER BY a.nume
";
$rez = $conn->query($sql);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=statistici_soferi_' . date('Y-m-d_H-i') . '.csv');
$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM pentru Excel

fputcsv($out, [
    'Sofer', 'Total curse', 'Ture noi', 'Retur DA', 'Retur NU',
    'KM Total', 'KM Brasov', 'KM Grila', 'KM GPS',
    'Total consum (L)', 'Consum km GPS (L/100km)', 'Consum km Total (L/100km)'
]);

$g_curse = 0; $g_km = 0.0; $g_km_gps = 0.0; $g_cons = 0.0;
$g_retur_da = 0; $g_retur_nu = 0;

if ($rez) {
    while ($r = $rez->fetch_assoc()) {
        $tkm    = (float)($r['total_km'] ?? 0);
        $tkmGps = (float)($r['total_km_gps'] ?? 0);
        $tcons  = (float)($r['total_consum_l'] ?? 0);
        $fallback = ($r['medie_consum_procent'] !== null && $r['medie_consum_procent'] > 0) ? (float)$r['medie_consum_procent'] : 0;
        $cons_mediu_km  = ($tkm > 0 && $tcons > 0) ? ($tcons / $tkm * 100) : $fallback;
        $cons_mediu_gps = ($tkmGps > 0 && $tcons > 0) ? ($tcons / $tkmGps * 100) : $fallback;

        fputcsv($out, [
            $r['sofer_nume'] ?? 'Nesetat',
            (int)$r['total_curse'],
            (int)$r['nr_ture'],
            (int)$r['retur_da'],
            (int)$r['retur_nu'],
            number_format($tkm, 2, '.', ''),
            number_format((float)$r['km_brasov'], 2, '.', ''),
            number_format((float)$r['km_grila'], 2, '.', ''),
            number_format($tkmGps, 2, '.', ''),
            number_format($tcons, 2, '.', ''),
            $cons_mediu_gps > 0 ? number_format($cons_mediu_gps, 2, '.', '') : '0',
            $cons_mediu_km > 0 ? number_format($cons_mediu_km, 2, '.', '') : '0'
        ]);

        $g_curse    += (int)$r['total_curse'];
        $g_retur_da += (int)$r['retur_da'];
        $g_retur_nu += (int)$r['retur_nu'];
        $g_km       += $tkm;
        $g_km_gps   += $tkmGps;
        $g_cons     += $tcons;
    }
}

$g_cons_mediu_km  = $g_km > 0 && $g_cons > 0 ? $g_cons / $g_km * 100 : 0;
$g_cons_mediu_gps = $g_km_gps > 0 && $g_cons > 0 ? $g_cons / $g_km_gps * 100 : 0;

fputcsv($out, []);
fputcsv($out, [
    'TOTAL', $g_curse, '-', $g_retur_da, $g_retur_nu,
    number_format($g_km, 2, '.', ''), '-', '-',
    number_format($g_km_gps, 2, '.', ''),
    number_format($g_cons, 2, '.', ''),
    $g_cons_mediu_gps > 0 ? number_format($g_cons_mediu_gps, 2, '.', '') : '0',
    $g_cons_mediu_km > 0 ? number_format($g_cons_mediu_km, 2, '.', '') : '0'
]);

fclose($out);
exit;
