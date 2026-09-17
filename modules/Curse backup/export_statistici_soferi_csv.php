<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$role = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
$isSecretara = ($role === 'secretara');
if (!$isAdmin && !$isSecretara) {
    die("Acces interzis.");
}

// IMPORTANT: perioada din export se calculează după data încărcării (data_ora_incarcare / created_at),
// nu după data cursei (c.data).
$data_start = $_GET['data_start'] ?? '';
$data_end   = $_GET['data_end'] ?? '';
$sofer_id   = $_GET['sofer_id'] ?? 'all';
$tip_cursa  = $_GET['tip_cursa'] ?? 'all';
$doar_ture  = isset($_GET['doar_ture']) ? 1 : 0;
$doar_retur = isset($_GET['doar_retur']) ? 1 : 0;

$conditions = [];

if ($data_start !== '') {
    $safe = $conn->real_escape_string($data_start);
    $conditions[] = "DATE(COALESCE(c.data_ora_incarcare, c.created_at, c.data)) >= '{$safe}'";
}
if ($data_end !== '') {
    $safe = $conn->real_escape_string($data_end);
    $conditions[] = "DATE(COALESCE(c.data_ora_incarcare, c.created_at, c.data)) <= '{$safe}'";
}

if ($sofer_id !== '' && $sofer_id !== 'all') {
    $conditions[] = "c.sofer_id = " . (int)$sofer_id;
}

if ($tip_cursa !== '' && $tip_cursa !== 'all') {
    $tip = $conn->real_escape_string($tip_cursa);
    $conditions[] = "c.tip_cursa = '{$tip}'";
}

if ($doar_ture) {
    $conditions[] = "c.tura_noua = 1";
}

if ($doar_retur) {
    $conditions[] = "c.retur_ambalaje = 1";
}

$whereSql = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';

$sql = "
    SELECT
        a.id AS sofer_id,
        a.nume AS sofer_nume,
        COUNT(c.id) AS total_curse,
        SUM(CASE WHEN c.retur_ambalaje = 1 THEN 1 ELSE 0 END) AS retur_da,
        SUM(CASE WHEN c.retur_ambalaje = 0 THEN 1 ELSE 0 END) AS retur_nu,
        COALESCE(SUM(c.km), 0) AS total_km,
        COALESCE(SUM((c.consum_litri * c.km) / 100), 0) AS total_consum_l
    FROM curse c
    LEFT JOIN angajati a ON c.sofer_id = a.id
    {$whereSql}
    GROUP BY a.id, a.nume
    ORDER BY a.nume
";

$rez = $conn->query($sql);

header('Content-Type: text/csv; charset=utf-8');
$filename = 'statistici_soferi_' . date('Y-m-d_H-i') . '.csv';
header('Content-Disposition: attachment; filename=' . $filename);

$out = fopen('php://output', 'w');
// BOM pentru Excel
fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

fputcsv($out, [
    'Sofer',
    'Total curse',
    'Retur DA',
    'Retur NU',
    'Total km',
    'Total consum (L)',
    'Consum mediu (L/100km)'
]);

$g_total_curse = 0;
$g_retur_da = 0;
$g_retur_nu = 0;
$g_total_km = 0.0;
$g_total_cons = 0.0;

if ($rez) {
    while ($r = $rez->fetch_assoc()) {
        $tkm = (float)($r['total_km'] ?? 0);
        $tcons = (float)($r['total_consum_l'] ?? 0);
        $cons100 = ($tkm > 0 && $tcons > 0) ? ($tcons * 100 / $tkm) : 0;

        fputcsv($out, [
            $r['sofer_nume'] ?? 'Nesetat',
            (int)($r['total_curse'] ?? 0),
            (int)($r['retur_da'] ?? 0),
            (int)($r['retur_nu'] ?? 0),
            number_format($tkm, 2, '.', ''),
            number_format($tcons, 2, '.', ''),
            number_format($cons100, 2, '.', '')
        ]);

        $g_total_curse += (int)($r['total_curse'] ?? 0);
        $g_retur_da += (int)($r['retur_da'] ?? 0);
        $g_retur_nu += (int)($r['retur_nu'] ?? 0);
        $g_total_km += $tkm;
        $g_total_cons += $tcons;
    }
}

$g_cons100 = ($g_total_km > 0 && $g_total_cons > 0) ? ($g_total_cons * 100 / $g_total_km) : 0;

fputcsv($out, []);
fputcsv($out, [
    'TOTAL',
    $g_total_curse,
    $g_retur_da,
    $g_retur_nu,
    number_format($g_total_km, 2, '.', ''),
    number_format($g_total_cons, 2, '.', ''),
    number_format($g_cons100, 2, '.', '')
]);

fclose($out);
exit;
