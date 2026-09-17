<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');
$id = (int)($_GET['id'] ?? 0);

$b = $conn->query("
    SELECT b.*,
           a.nume AS sofer_nume,
           m.numar_inmatriculare AS camion_nr,
           r.numar_inmatriculare AS remorca_nr
    FROM bursa b
    LEFT JOIN angajati a ON a.id = b.sofer_id
    LEFT JOIN masini m ON m.id = b.camion_id
    LEFT JOIN remorci r ON r.id = b.remorca_id
    WHERE b.id = $id
")->fetch_assoc();

if (!$b) { die("Bursa nu există."); }

$locatii = $conn->query("SELECT * FROM bursa_locatii WHERE bursa_id = $id ORDER BY id ASC");
$stats = $conn->query("
    SELECT COUNT(*) AS nr_locatii,
           SUM(IFNULL(km,0)+IFNULL(gol1_km,0)) AS total_km,
           AVG(IFNULL(consum,0)+IFNULL(gol1_consum,0)) AS media_consum,
           SUM(IFNULL(consum,0)+IFNULL(gol1_consum,0)) AS total_consum,
           SUM(IFNULL(incasare,0)) AS total_incasare
    FROM bursa_locatii WHERE bursa_id = $id
")->fetch_assoc();
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Print Bursa #<?= $id ?></title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 11px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #000; padding: 3px 4px; }
        th { background: #eee; }
        .noprint { margin: 10px 0; }
        @media print { .noprint { display:none; } }
    </style>
</head>
<body>

<h2>Bursa #<?= $id ?></h2>

<p><strong>Șofer:</strong> <?= htmlspecialchars($b['sofer_nume']) ?></p>
<p><strong>Camion:</strong> <?= htmlspecialchars($b['camion_nr']) ?> &nbsp;
   <strong>Remorcă:</strong> <?= htmlspecialchars($b['remorca_nr']) ?></p>
<p><strong>Tip cursă:</strong> <?= htmlspecialchars($b['tip_cursa']) ?></p>
<p><strong>Perioadă:</strong> <?= $b['data_start'] ?: '-' ?> – <?= $b['data_end'] ?: '-' ?></p>
<p><strong>Observații generale:</strong> <?= nl2br(htmlspecialchars($b['observatii_generale'])) ?></p>
<?php if ($isAdmin): ?>
<p><strong>Total încasare:</strong> <?= number_format((float)($stats['total_incasare'] ?? 0), 2) ?></p>
<?php endif; ?>

<table>
    <thead>
        <tr>
            <th>#</th>
            <th>Data încărcare</th>
            <th>Loc încărcare</th>
            <th>Data descărcare</th>
            <th>Loc descărcare</th>
            <th>Comanda nr.</th>
            <th>Observații</th>
            <th>KM</th>
            <th>Consum</th>
            <?php if ($isAdmin): ?><th>Încasare</th><?php endif; ?>
            <th>Alte comentarii</th>
        </tr>
    </thead>
    <tbody>
        <?php $i=1; while($l = $locatii->fetch_assoc()): ?>
        <tr>
            <td><?= $i++ ?></td>
            <td><?= $l['data_incarcare'] ?></td>
            <td><?= htmlspecialchars($l['loc_incarcare']) ?></td>
            <td><?= $l['data_descarcare'] ?></td>
            <td><?= htmlspecialchars($l['loc_descarcare']) ?></td>
            <td><?= htmlspecialchars($l['comanda_nr']) ?></td>
            <td><?= htmlspecialchars($l['observatii']) ?><?php if (!empty($l['gol1_de_la']) || !empty($l['gol1_pana_la']) || (float)($l['gol1_km'] ?? 0) > 0 || (float)($l['gol1_consum'] ?? 0) > 0): ?><br><small>Gol: <?= htmlspecialchars($l['gol1_de_la'] ?? '') ?> → <?= htmlspecialchars($l['gol1_pana_la'] ?? '') ?> (<?= number_format((float)($l['gol1_km'] ?? 0),1) ?> km / <?= number_format((float)($l['gol1_consum'] ?? 0),2) ?>)</small><?php endif; ?></td>
            <td style="text-align:right;"><?= number_format((float)$l['km'] + (float)($l['gol1_km'] ?? 0),1) ?></td>
            <td style="text-align:right;"><?= number_format((float)$l['consum'] + (float)($l['gol1_consum'] ?? 0),2) ?></td>
            <?php if ($isAdmin): ?><td style="text-align:right;"><?= number_format((float)($l['incasare'] ?? 0), 2) ?></td><?php endif; ?>
            <td><?= htmlspecialchars($l['alte_comentarii']) ?></td>
        </tr>
        <?php endwhile; ?>
    </tbody>
</table>

<h3>Statistici</h3>
<ul>
    <li>Număr locații: <?= (int)$stats['nr_locatii'] ?></li>
    <li>Total KM: <?= number_format((float)$stats['total_km'],1) ?></li>
    <li>Consum mediu (L/100 km): <?= $stats['media_consum'] !== null ? number_format((float)$stats['media_consum'],2) : '-' ?></li>
    <li>Total consum: <?= $stats['total_consum'] !== null ? number_format((float)$stats['total_consum'],2) : '-' ?></li>
    <?php if ($isAdmin): ?><li>Total încasare: <?= number_format((float)($stats['total_incasare'] ?? 0), 2) ?></li><?php endif; ?>
</ul>

<div class="noprint">
    <button onclick="window.print()">Print</button>
</div>

</body>
</html>
