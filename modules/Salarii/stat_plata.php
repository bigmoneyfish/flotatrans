<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

function ensureFluturasAchitatColumns($conn) {
    $columns = [
        'total_achitat'      => "TINYINT(1) NOT NULL DEFAULT 0",
        'total_achitat_mod'  => "VARCHAR(20) NULL DEFAULT NULL",
        'total_achitat_data' => "DATE NULL DEFAULT NULL",
    ];

    foreach ($columns as $name => $definition) {
        $safe = $conn->real_escape_string($name);
        $exists = $conn->query("SHOW COLUMNS FROM salarii LIKE '$safe'");
        if (!$exists || $exists->num_rows === 0) {
            $conn->query("ALTER TABLE salarii ADD `$name` $definition");
        }
    }
}

ensureFluturasAchitatColumns($conn);

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money($value) {
    return number_format((float)$value, 2, ',', '.') . ' lei';
}

function moneyCsv($value) {
    return number_format((float)$value, 2, '.', '');
}

function lunaRo($luna) {
    $luni_ro = [
        '01' => 'Ianuarie', '02' => 'Februarie', '03' => 'Martie', '04' => 'Aprilie',
        '05' => 'Mai', '06' => 'Iunie', '07' => 'Iulie', '08' => 'August',
        '09' => 'Septembrie', '10' => 'Octombrie', '11' => 'Noiembrie', '12' => 'Decembrie'
    ];

    $parts = explode('-', (string)$luna);
    if (count($parts) !== 2) return (string)$luna;

    return ($luni_ro[$parts[1]] ?? $parts[1]) . ' ' . $parts[0];
}

function lunaFisier($luna) {
    return str_replace(' ', '_', lunaRo($luna));
}

function dataRo($date) {
    if (!$date || $date === '0000-00-00') return '-';
    $time = strtotime($date);
    return $time ? date('d.m.Y', $time) : $date;
}

function getDateAngajat($conn, $key) {
    static $cache = [];

    $key = (string)$key;
    if (isset($cache[$key])) return $cache[$key];

    $table = '';
    $prefix = '';

    if (strpos($key, 'SOF-') === 0) {
        $table = 'soferi';
        $prefix = 'SOF-';
    } elseif (strpos($key, 'ANG-') === 0) {
        $table = 'angajati';
        $prefix = 'ANG-';
    }

    if (!$table) {
        return $cache[$key] = ['nume' => 'Necunoscut', 'prenume' => '', 'complet' => 'Necunoscut'];
    }

    $id = (int)str_replace($prefix, '', $key);
    $stmt = $conn->prepare("SELECT nume FROM {$table} WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row) {
        $label = $table === 'soferi' ? 'Sofer sters' : 'Angajat sters';
        return $cache[$key] = ['nume' => $label, 'prenume' => '', 'complet' => $label];
    }

    $complet = trim($row['nume'] ?? '');
    $parts = preg_split('/\s+/', $complet, 2);

    return $cache[$key] = [
        'nume' => $parts[0] ?? $complet,
        'prenume' => $parts[1] ?? '',
        'complet' => $complet ?: 'Necunoscut',
    ];
}

function modText($mod) {
    $map = [
        'bt' => 'BT',
        'banca' => 'Banca',
        'numerar' => 'Numerar',
    ];

    return $map[$mod] ?? '-';
}

function addModSummary(&$summary, $mod, $amount) {
    $amount = (float)$amount;
    if (!$mod || $amount == 0.0) return;
    if (!isset($summary[$mod])) $summary[$mod] = 0;
    $summary[$mod] += $amount;
}

/* Luni disponibile */
$luni_res = $conn->query("SELECT DISTINCT luna FROM salarii ORDER BY luna DESC");
$luni = [];
while ($l = $luni_res->fetch_assoc()) {
    $luni[] = $l['luna'];
}

$luna_sel = $_GET['luna'] ?? ($luni[0] ?? '');
$export_csv = isset($_GET['export']) && $_GET['export'] === 'csv';
$pdf_mode = isset($_GET['pdf']) && $_GET['pdf'] === '1';

$salarii = [];
if ($luna_sel) {
    $stmt = $conn->prepare("SELECT * FROM salarii WHERE luna = ? ORDER BY id ASC");
    $stmt->bind_param('s', $luna_sel);
    $stmt->execute();
    $res = $stmt->get_result();

    while ($row = $res->fetch_assoc()) {
        $date = getDateAngajat($conn, $row['sofer_id']);
        $row['_nume'] = $date['nume'];
        $row['_prenume'] = $date['prenume'];
        $row['_complet'] = $date['complet'];
        $salarii[] = $row;
    }

    usort($salarii, function ($a, $b) {
        return strcasecmp($a['_complet'], $b['_complet']);
    });
}

$totaluri = [
    'salariu_total' => 0,
    'salariu_net' => 0,
    'diurna' => 0,
    'avans' => 0,
    'total_plata' => 0,
];

$mod_summary = ['bt' => 0, 'banca' => 0, 'numerar' => 0];

foreach ($salarii as $s) {
    $totaluri['salariu_total'] += (float)($s['salariu_brut'] ?? 0);
    $totaluri['salariu_net'] += (float)($s['sporuri'] ?? 0);
    $totaluri['diurna'] += (float)($s['salariu_net'] ?? 0);
    $totaluri['avans'] += (float)($s['avans'] ?? 0);
    if (empty($s['total_achitat'])) {
        $totaluri['total_plata'] += (float)($s['total'] ?? 0);
    }

    addModSummary($mod_summary, $s['salariu_net_mod'] ?? '', $s['sporuri'] ?? 0);
    addModSummary($mod_summary, $s['diurna_mod'] ?? '', $s['salariu_net'] ?? 0);
    addModSummary($mod_summary, $s['avans_mod'] ?? '', $s['avans'] ?? 0);
    if (!empty($s['total_achitat'])) {
        addModSummary($mod_summary, $s['total_achitat_mod'] ?? '', $s['total'] ?? 0);
    }
}

if ($export_csv && $luna_sel && !empty($salarii)) {
    $filename = 'Stat_Plata_' . lunaFisier($luna_sel) . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Nr. crt.', 'Nume', 'Prenume', 'Salariu total', 'Salariu net', 'Mod sal. net',
        'Diurna', 'Mod diurna', 'Avans', 'Mod avans', 'Rest de plata'
    ], ';');

    foreach ($salarii as $index => $s) {
        fputcsv($out, [
            $index + 1,
            $s['_nume'],
            $s['_prenume'],
            moneyCsv($s['salariu_brut'] ?? 0),
            moneyCsv($s['sporuri'] ?? 0),
            modText($s['salariu_net_mod'] ?? ''),
            moneyCsv($s['salariu_net'] ?? 0),
            modText($s['diurna_mod'] ?? ''),
            moneyCsv($s['avans'] ?? 0),
            modText($s['avans_mod'] ?? ''),
            !empty($s['total_achitat']) ? 'Platit' : moneyCsv($s['total'] ?? 0),
        ], ';');
    }

    fputcsv($out, [
        '', 'TOTAL', '',
        moneyCsv($totaluri['salariu_total']),
        moneyCsv($totaluri['salariu_net']), '',
        moneyCsv($totaluri['diurna']), '',
        moneyCsv($totaluri['avans']), '',
        moneyCsv($totaluri['total_plata']),
    ], ';');

    fclose($out);
    exit();
}

$page_title = 'Stat de plata - ' . ($luna_sel ? lunaRo($luna_sel) : '');
$base_url = '/flotatrans/Salarii/stat_plata';
$query_luna = $luna_sel ? '?luna=' . urlencode($luna_sel) : '';
?>
<!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($page_title) ?></title>
<style>
:root {
    --ink: #101828;
    --muted: #667085;
    --line: #d0d5dd;
    --soft-line: #eaecf0;
    --paper: #ffffff;
    --bg: #f2f4f7;
    --brand: #1d4ed8;
    --brand-dark: #1e3a8a;
    --green: #047857;
    --purple: #6d28d9;
    --amber: #b45309;
}
* { box-sizing: border-box; }
body {
    margin: 0;
    background: var(--bg);
    color: var(--ink);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 14px;
    line-height: 1.45;
}
a { color: inherit; }
.page-wrap {
    width: min(1280px, calc(100% - 32px));
    margin: 28px auto 48px;
}
.topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 18px;
}
.title-group h1 {
    margin: 0;
    font-size: 30px;
    line-height: 1.1;
    letter-spacing: -0.03em;
}
.title-group p {
    margin: 6px 0 0;
    color: var(--muted);
}
.btn-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.btn, button.btn {
    border: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 40px;
    padding: 10px 14px;
    border-radius: 10px;
    color: #fff;
    text-decoration: none;
    font-weight: 700;
    font-size: 13px;
    cursor: pointer;
    box-shadow: 0 1px 2px rgba(16, 24, 40, 0.12);
}
.btn.secondary { background: #475467; }
.btn.green { background: var(--green); }
.btn.blue { background: var(--brand); }
.btn.purple { background: var(--purple); }
.btn.light {
    background: #fff;
    color: #344054;
    border: 1px solid var(--line);
}
.panel {
    background: #fff;
    border: 1px solid var(--soft-line);
    border-radius: 16px;
    box-shadow: 0 10px 24px rgba(16, 24, 40, 0.08);
}
.controls {
    padding: 18px;
    margin-bottom: 18px;
}
.controls form {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 14px;
}
.field label {
    display: block;
    color: #344054;
    font-weight: 700;
    font-size: 13px;
    margin-bottom: 6px;
}
select {
    min-width: 230px;
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: 10px 12px;
    background: #fff;
    color: #101828;
    min-height: 40px;
}
.document {
    overflow: hidden;
}
.doc-head {
    padding: 24px 28px;
    border-bottom: 1px solid var(--soft-line);
    background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%);
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 18px;
    align-items: start;
}
.company h2 {
    margin: 0;
    font-size: 22px;
    letter-spacing: -0.02em;
}
.company p, .meta p { margin: 4px 0 0; color: var(--muted); }
.doc-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border: 1px solid #bfdbfe;
    background: #eff6ff;
    color: var(--brand-dark);
    border-radius: 999px;
    padding: 7px 11px;
    font-size: 12px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .06em;
}
.meta {
    text-align: right;
    min-width: 210px;
}
.meta strong {
    display: block;
    font-size: 20px;
    margin-top: 7px;
}
.summary-grid {
    padding: 18px 28px 4px;
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 12px;
}
.summary-card {
    border: 1px solid var(--soft-line);
    border-radius: 14px;
    padding: 13px;
    background: #fcfcfd;
}
.summary-card span {
    display: block;
    color: var(--muted);
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .05em;
}
.summary-card strong {
    display: block;
    margin-top: 6px;
    font-size: 16px;
    letter-spacing: -0.02em;
}
.summary-card.highlight {
    background: #eff6ff;
    border-color: #bfdbfe;
}
.summary-card.highlight strong { color: var(--brand-dark); }
.table-wrap { padding: 18px 28px 8px; overflow-x: auto; }
table {
    width: 100%;
    border-collapse: collapse;
}
.main-table {
    min-width: 1080px;
    border: 1px solid var(--line);
    border-radius: 12px;
    overflow: hidden;
}
th, td {
    padding: 10px 9px;
    border-bottom: 1px solid var(--soft-line);
    vertical-align: middle;
}
th {
    background: #f2f4f7;
    color: #344054;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .04em;
    text-align: left;
}
tbody tr:nth-child(even) td { background: #fcfcfd; }
tbody tr:hover td { background: #f8fbff; }
tfoot td {
    background: #eff6ff;
    border-top: 2px solid #93c5fd;
    font-weight: 800;
    color: #1e3a8a;
}
.text-right { text-align: right; }
.text-center { text-align: center; }
.person-name { font-weight: 800; color: #101828; }
.person-sub { display: block; color: var(--muted); font-size: 12px; margin-top: 1px; }
.money { white-space: nowrap; font-weight: 700; }
.total-money { color: var(--brand-dark); font-weight: 900; }
.badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 999px;
    padding: 2px 8px;
    font-size: 11px;
    font-weight: 800;
    margin-top: 4px;
    white-space: nowrap;
}
.badge.bt { background: #dbeafe; color: #1d4ed8; }
.badge.banca { background: #ede9fe; color: #6d28d9; }
.badge.numerar { background: #dcfce7; color: #047857; }
.badge.empty { background: #f2f4f7; color: #667085; }
.signature-cell { width: 150px; }
.signature-line {
    height: 28px;
    border-bottom: 1px solid #667085;
    min-width: 125px;
}
.details-grid {
    padding: 12px 28px 22px;
    display: grid;
    grid-template-columns: 1.25fr .75fr;
    gap: 16px;
}
.mini-box {
    border: 1px solid var(--soft-line);
    border-radius: 14px;
    padding: 16px;
    background: #fff;
}
.mini-box h3 {
    margin: 0 0 10px;
    font-size: 15px;
}
.mini-table th, .mini-table td { padding: 8px; }
.mini-table th { font-size: 10px; }
.signature-area {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
    margin-top: 16px;
}
.sig-block p {
    margin: 0 0 32px;
    font-weight: 700;
}
.sig-block div {
    border-top: 1px solid #667085;
    padding-top: 6px;
    color: var(--muted);
    font-size: 12px;
}
.empty-state {
    padding: 28px;
    color: #92400e;
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 14px;
}
.info-state {
    padding: 28px;
    color: #475467;
    text-align: center;
    background: #fff;
    border: 1px solid var(--soft-line);
    border-radius: 14px;
}
.pdf-helper {
    width: min(1180px, calc(100% - 32px));
    margin: 14px auto;
    padding: 12px 14px;
    border-radius: 12px;
    background: #111827;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.pdf-helper p { margin: 0; color: #e5e7eb; }
.pdf-mode .page-wrap {
    width: min(1180px, calc(100% - 24px));
    margin-top: 14px;
}
.pdf-mode .panel {
    box-shadow: none;
    border-color: #cbd5e1;
}
@media (max-width: 1100px) {
    .summary-grid { grid-template-columns: repeat(3, 1fr); }
    .details-grid { grid-template-columns: 1fr; }
}
@media (max-width: 720px) {
    .page-wrap { width: calc(100% - 20px); margin-top: 18px; }
    .topbar, .doc-head { grid-template-columns: 1fr; display: block; }
    .btn-row { margin-top: 14px; }
    .meta { text-align: left; margin-top: 16px; }
    .summary-grid { grid-template-columns: 1fr; padding: 14px; }
    .table-wrap, .details-grid, .doc-head { padding-left: 14px; padding-right: 14px; }
}
@page {
    size: A4 landscape;
    margin: 8mm;
}
@media print {
    body { background: #fff; font-size: 10px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .screen-only, .no-print { display: none !important; }
    .page-wrap { width: 100%; margin: 0; }
    .panel { border: none; box-shadow: none; border-radius: 0; }
    .doc-head { padding: 0 0 8px; border-bottom: 1px solid #111827; background: #fff; }
    .company h2 { font-size: 16px; }
    .company p, .meta p { font-size: 10px; }
    .doc-badge { border: 1px solid #111827; color: #111827; background: #fff; padding: 4px 8px; }
    .meta strong { font-size: 14px; }
    .summary-grid { grid-template-columns: repeat(6, 1fr); padding: 8px 0; gap: 6px; }
    .summary-card { padding: 7px; border-radius: 6px; }
    .summary-card span { font-size: 8px; }
    .summary-card strong { font-size: 10px; }
    .table-wrap { padding: 4px 0 0; overflow: visible; }
    .main-table { min-width: 0; border-radius: 0; font-size: 9px; }
    th, td { padding: 4px 4px; }
    th { font-size: 7.5px; }
    tbody tr:nth-child(even) td { background: #fff; }
    tbody tr:hover td { background: inherit; }
    .person-sub, .badge { font-size: 8px; }
    .signature-cell { width: 95px; }
    .signature-line { height: 20px; min-width: 85px; }
    .details-grid { padding: 8px 0 0; grid-template-columns: 1.1fr .9fr; gap: 8px; page-break-inside: avoid; }
    .mini-box { border-radius: 0; padding: 8px; }
    .mini-box h3 { font-size: 10px; margin-bottom: 6px; }
    .mini-table th, .mini-table td { padding: 4px; font-size: 9px; }
    .signature-area { gap: 10px; margin-top: 10px; }
    .sig-block p { margin-bottom: 22px; }
}
</style>
</head>
<body class="<?= $pdf_mode ? 'pdf-mode' : '' ?>">

<?php if (!$pdf_mode): ?>
    <?php include "../../layout/header.php"; ?>
<?php endif; ?>

<?php if ($pdf_mode): ?>
<div class="pdf-helper screen-only">
    <p><strong>Varianta PDF:</strong> pagina este pregatita pentru salvare ca PDF. Foloseste Print / Save as PDF din browser.</p>
    <a class="btn light" href="<?= h($base_url . $query_luna) ?>">Inapoi</a>
</div>
<?php endif; ?>

<div class="page-wrap">

    <?php if (!$pdf_mode): ?>
    <div class="topbar screen-only">
        <div class="title-group">
            <h1>Stat de plata</h1>
            <p>Centralizare lunara salarii, diurne, avansuri si resturi de plata.</p>
        </div>
        <div class="btn-row">
            <a href="/flotatrans/Salarii/list" class="btn light">&larr; Inapoi la salarii</a>
        </div>
    </div>

    <div class="panel controls screen-only">
        <form method="GET" action="<?= h($base_url) ?>">
            <div class="field">
                <label for="luna">Selecteaza luna</label>
                <select id="luna" name="luna" >
                    <option value="">-- alege luna --</option>
                    <?php foreach ($luni as $l): ?>
                        <option value="<?= h($l) ?>" <?= $luna_sel === $l ? 'selected' : '' ?>>
                            <?= h(lunaRo($l)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button class="btn secondary" type="submit">Afiseaza</button>

            <?php if ($luna_sel && !empty($salarii)): ?>
                <a href="<?= h($base_url . '?luna=' . urlencode($luna_sel) . '&export=csv') ?>" class="btn green">Export CSV</a>
                <a href="<?= h($base_url . '?luna=' . urlencode($luna_sel) . '&pdf=1') ?>" class="btn blue" target="_blank">Export PDF</a>
                <span style="color:#667085;font-size:12px;">PDF-ul se salveaza din fereastra print a browserului, fara JS/librarii externe.</span>
            <?php endif; ?>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($luna_sel && !empty($salarii)): ?>
    <section class="panel document">
        <header class="doc-head">
            <div class="company">
                <span class="doc-badge">Stat de plata</span>
                <h2>AUTOTRANSPORT NIS&amp;LECA S.R.L.</h2>
                <p>Sfantu Gheorghe, Romania &bull; CIF: 38299261 &bull; Nr. Reg: J14/505/2017</p>
            </div>
            <div class="meta">
                <p>Luna salarizare</p>
                <strong><?= h(lunaRo($luna_sel)) ?></strong>
                <p>Generat la <?= h(date('d.m.Y')) ?></p>
            </div>
        </header>

        <div class="summary-grid">
            <div class="summary-card"><span>Angajati</span><strong><?= count($salarii) ?></strong></div>
            <div class="summary-card"><span>Salariu total</span><strong><?= h(money($totaluri['salariu_total'])) ?></strong></div>
            <div class="summary-card"><span>Salariu net</span><strong><?= h(money($totaluri['salariu_net'])) ?></strong></div>
            <div class="summary-card"><span>Diurna</span><strong><?= h(money($totaluri['diurna'])) ?></strong></div>
            <div class="summary-card"><span>Avans</span><strong><?= h(money($totaluri['avans'])) ?></strong></div>
            <div class="summary-card highlight"><span>Rest de plata</span><strong><?= h(money($totaluri['total_plata'])) ?></strong></div>
        </div>

        <div class="table-wrap">
            <table class="main-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:46px;">Nr.</th>
                        <th>Angajat</th>
                        <th class="text-right">Salariu total</th>
                        <th class="text-right">Salariu net</th>
                        <th class="text-right">Diurna</th>
                        <th class="text-right">Avans</th>
                        <th class="text-right">Rest de plata</th>
                        <th class="text-center signature-cell">Semnatura</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($salarii as $index => $s): ?>
                    <tr>
                        <td class="text-center"><?= $index + 1 ?></td>
                        <td>
                            <span class="person-name"><?= h($s['_complet']) ?></span>
                            <span class="person-sub">Nume: <?= h($s['_nume']) ?> &bull; Prenume: <?= h($s['_prenume'] ?: '-') ?></span>
                        </td>
                        <td class="text-right money"><?= h(money($s['salariu_brut'] ?? 0)) ?></td>
                        <td class="text-right money">
                            <?= h(money($s['sporuri'] ?? 0)) ?><br>
                            <span class="badge <?= h(($s['salariu_net_mod'] ?? '') ?: 'empty') ?>"><?= h(modText($s['salariu_net_mod'] ?? '')) ?><?= !empty($s['salariu_net_data']) ? ' / ' . h(dataRo($s['salariu_net_data'])) : '' ?></span>
                        </td>
                        <td class="text-right money">
                            <?= h(money($s['salariu_net'] ?? 0)) ?><br>
                            <span class="badge <?= h(($s['diurna_mod'] ?? '') ?: 'empty') ?>"><?= h(modText($s['diurna_mod'] ?? '')) ?><?= !empty($s['diurna_data']) ? ' / ' . h(dataRo($s['diurna_data'])) : '' ?></span>
                        </td>
                        <td class="text-right money">
                            <?= h(money($s['avans'] ?? 0)) ?><br>
                            <span class="badge <?= h(($s['avans_mod'] ?? '') ?: 'empty') ?>"><?= h(modText($s['avans_mod'] ?? '')) ?><?= !empty($s['avans_data']) ? ' / ' . h(dataRo($s['avans_data'])) : '' ?></span>
                        </td>
                        <td class="text-right money total-money"><?= !empty($s['total_achitat']) ? 'Platit' : h(money($s['total'] ?? 0)) ?></td>
                        <td class="signature-cell"><div class="signature-line"></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2" class="text-right">TOTAL</td>
                        <td class="text-right"><?= h(money($totaluri['salariu_total'])) ?></td>
                        <td class="text-right"><?= h(money($totaluri['salariu_net'])) ?></td>
                        <td class="text-right"><?= h(money($totaluri['diurna'])) ?></td>
                        <td class="text-right"><?= h(money($totaluri['avans'])) ?></td>
                        <td class="text-right"><?= h(money($totaluri['total_plata'])) ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="details-grid">
            <div class="mini-box">
                <h3>Centralizator pe metoda de plata</h3>
                <table class="mini-table">
                    <thead>
                        <tr>
                            <th>Metoda</th>
                            <th class="text-right">Suma</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>BT</td><td class="text-right money"><?= h(money($mod_summary['bt'] ?? 0)) ?></td></tr>
                        <tr><td>Banca</td><td class="text-right money"><?= h(money($mod_summary['banca'] ?? 0)) ?></td></tr>
                        <tr><td>Numerar</td><td class="text-right money"><?= h(money($mod_summary['numerar'] ?? 0)) ?></td></tr>
                    </tbody>
                    <tfoot>
                        <tr><td>Total metode marcate</td><td class="text-right"><?= h(money(array_sum($mod_summary))) ?></td></tr>
                    </tfoot>
                </table>
            </div>

            <div class="mini-box">
                <h3>Semnaturi document</h3>
                <div class="signature-area">
                    <div class="sig-block">
                        <p>Intocmit,</p>
                        <div>Semnatura si stampila</div>
                    </div>
                    <div class="sig-block">
                        <p>Verificat,</p>
                        <div>Semnatura</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php elseif ($luna_sel && empty($salarii)): ?>
        <div class="empty-state">Nu exista salarii inregistrate pentru luna selectata.</div>
    <?php else: ?>
        <div class="info-state">Selecteaza o luna pentru a vedea statul de plata.</div>
    <?php endif; ?>

</div>

</body>
</html>
