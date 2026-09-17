<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) die("ID invalid.");

$role = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
$isSecretara = ($role === 'secretara');

// luăm cursa
$q = $conn->query("
    SELECT 
        c.*,
        a.nume AS sofer_nume,
        m.numar_inmatriculare AS camion_nr,
        r.numar_inmatriculare AS remorca_nr
    FROM curse c
    LEFT JOIN angajati a ON c.sofer_id = a.id
    LEFT JOIN masini m ON c.camion_id = m.id
    LEFT JOIN remorci r ON c.remorca_id = r.id
    WHERE c.id = $id
");
$c = $q->fetch_assoc();
if (!$c) die("Cursa nu există.");

function cursaFinanceDisplay(array $row): array {
    $incNet = (float)($row['incasare'] ?? 0);
    $discPct = (float)($row['discount_procent'] ?? 0);
    $discNet = (float)($row['discount_suma'] ?? 0);
    if ($discPct <= 0 && $discNet <= 0) {
        $t = $row['discount_tip'] ?? null;
        $v = (float)($row['discount_valoare'] ?? 0);
        if ($t === 'fix') {
            $discNet = $v;
        } elseif ($t === 'procent') {
            $discPct = $v;
            $discNet = round($incNet * $v / 100, 2);
        }
    }
    $totalNet = (float)($row['incasare_totala'] ?? 0);
    if ($totalNet <= 0) {
        $totalNet = max($incNet - $discNet, 0);
    }
    $cotaTva = isset($row['cota_tva']) ? (float)$row['cota_tva'] : 19.0;
    $factorTva = 1 + ($cotaTva / 100);
    $incGross = isset($row['incasare_cu_tva']) && $row['incasare_cu_tva'] !== null ? (float)$row['incasare_cu_tva'] : round($incNet * $factorTva, 2);
    $discGross = isset($row['discount_suma_cu_tva']) && $row['discount_suma_cu_tva'] !== null ? (float)$row['discount_suma_cu_tva'] : round($discNet * $factorTva, 2);
    $totalGross = isset($row['incasare_totala_cu_tva']) && $row['incasare_totala_cu_tva'] !== null ? (float)$row['incasare_totala_cu_tva'] : round($totalNet * $factorTva, 2);
    return [$incNet, $discPct, $discNet, $totalNet, $incGross, $discGross, $totalGross, $cotaTva];
}
[$incNet, $discPct, $discNet, $totalNet, $incGross, $discGross, $totalGross, $cotaTva] = cursaFinanceDisplay($c);

$stationari = [];
if ($isAdmin) {
    $qs = $conn->query("SELECT locatie, ore, tarif_ora, total FROM stationari WHERE cursa_id = $id ORDER BY id");
    if ($qs) { while ($row = $qs->fetch_assoc()) $stationari[] = $row; }
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="UTF-8">
<title>Print PDF – Cursa #<?= $id ?></title>

<style>
    body {
        font-family: Arial, sans-serif;
        font-size: 13px;
        margin: 20px;
    }
    h1 {
        text-align: center;
        margin-bottom: 20px;
        font-size: 20px;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 25px;
    }
    table, td, th {
        border: 1px solid #000;
    }
    td, th {
        padding: 6px 8px;
    }
    th {
        background: #f2f2f2;
    }

    @media print {
        body { margin: 0; }
        .no-print { display: none; }
    }
</style>
</head>
<body>

<div class="no-print" style="text-align:right; margin-bottom:10px;">
    <button onclick="window.print()" 
            style="padding:6px 12px; background:#000; color:white; border:0; cursor:pointer;">
        🖨 Printează / Export PDF
    </button>
</div>

<h1>Cursa #<?= $id ?></h1>

<table>
    <tr><th>Data</th><td><?= $c['data'] ?></td></tr>
    <tr><th>Șofer</th><td><?= htmlspecialchars($c['sofer_nume'] ?: $c['sofer_manual']) ?></td></tr>
    <tr><th>Camion</th><td><?= htmlspecialchars($c['camion_nr']) ?></td></tr>
    <tr><th>Remorcă</th><td><?= htmlspecialchars($c['remorca_nr'] ?: '-') ?></td></tr>
    <tr><th>Loc încărcare</th><td><?= htmlspecialchars($c['loc_incarcare']) ?></td></tr>
    <tr><th>Loc descărcare</th><td><?= htmlspecialchars($c['loc_descarcare']) ?></td></tr>

    <!-- ADĂUGAT -->
    
    <tr>
        <th>Zi încărcare (manual)</th>
        <td><?= htmlspecialchars($c['zi_incarcare'] ?? '-') ?></td>
    </tr>
    <tr>
        <th>Ora încărcare stabilită</th>
        <td><?= !empty($c['ora_incarcare_stabilita']) ? htmlspecialchars(substr($c['ora_incarcare_stabilita'],0,5)) : '-' ?></td>
    </tr>
    <tr>
        <th>Data și ora încărcare</th>
        <td>
            <?= $c['data_ora_incarcare']
                ? date('d.m.Y H:i', strtotime($c['data_ora_incarcare']))
                : '-' ?>
        </td>
    </tr>
<tr>
        <th>Data și ora descărcare</th>
        <td>
            <?= $c['data_ora_descarcare']
                ? date('d.m.Y H:i', strtotime($c['data_ora_descarcare']))
                : '-' ?>
        </td>
    </tr>

    <tr><th>Număr cursă</th><td><?= htmlspecialchars($c['numar_cursa']) ?></td></tr>
    <tr><th>Tip cursă</th><td><?= $c['tip_cursa'] ?></td></tr>
    <tr><th>TURĂ nouă</th><td><?= $c['tura_noua'] ? 'DA' : 'NU' ?></td></tr>
    <tr><th>Cursa extra</th><td><?= !empty($c['cursa_extra']) ? 'DA' : 'NU' ?></td></tr>
    <tr><th>Retur ambalaje</th><td><?= $c['retur_ambalaje'] ? 'DA' : 'NU' ?></td></tr>
    <tr><th>KM Total</th><td><?= $c['km'] ?></td></tr>
    <tr><th>KM Brașov</th><td><?= $c['km_brasov'] ?? '-' ?></td></tr>
    <tr><th>KM Grilă</th><td><?= $c['km_grila'] ?? '-' ?></td></tr>
    <tr><th>Consum (L)</th><td><?= number_format($c['consum_litri'],2) ?></td></tr>
    <tr><th>Observații</th><td><?= nl2br(htmlspecialchars($c['observatii'])) ?></td></tr>

    <?php if (!$isSecretara): ?>
    <tr><th>Încasare fără TVA</th><td><?= number_format($incNet,2) ?> lei</td></tr>
    <tr><th>Încasare cu TVA</th><td><?= number_format($incGross,2) ?> lei</td></tr>
    <tr>
        <th>Discount</th>
        <td>
            <?php if ($discPct > 0): ?>
                <?= number_format($discPct,2) ?>%
                (<?= number_format($discNet,2) ?> lei fără TVA / <?= number_format($discGross,2) ?> lei cu TVA)
            <?php elseif ($discNet > 0): ?>
                <?= number_format($discNet,2) ?> lei fără TVA
            <?php else: ?>
                -
            <?php endif; ?>
        </td>
    </tr>
    <tr><th>Cota TVA</th><td><?= number_format($cotaTva,2) ?>%</td></tr>
    <tr><th>Încasare totală fără TVA</th><td><?= number_format($totalNet,2) ?> lei</td></tr>
    <tr><th>Încasare totală cu TVA</th><td><?= number_format($totalGross,2) ?> lei</td></tr>
    <?php endif; ?>
</table>

<?php if ($isAdmin): ?>
    <h3>Staționări</h3>
    <?php if (empty($stationari)): ?>
        <p>-</p>
    <?php else: ?>
        <table border="1" cellpadding="5" cellspacing="0">
            <tr><th>Locație</th><th>Ore</th><th>Tarif/oră</th><th>Total</th></tr>
            <?php $sumSt=0; foreach ($stationari as $st): $sumSt += (float)($st['total'] ?? 0); ?>
                <tr>
                    <td><?= htmlspecialchars($st['locatie'] ?? '') ?></td>
                    <td><?= htmlspecialchars($st['ore'] ?? 0) ?></td>
                    <td><?= htmlspecialchars($st['tarif_ora'] ?? 0) ?></td>
                    <td><?= number_format((float)($st['total'] ?? 0), 2) ?></td>
                </tr>
            <?php endforeach; ?>
            <tr><th colspan="3" style="text-align:right;">Total staționări</th><th><?= number_format($sumSt,2) ?></th></tr>
        </table>
    <?php endif; ?>
<?php endif; ?>


</body>
</html>
