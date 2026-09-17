<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');
if (!$isAdmin) die("Acces interzis");

// Cerem din nou datele statistice
$curl = curl_init();
curl_setopt($curl, CURLOPT_URL, "http://localhost/".$_SERVER['REQUEST_URI']."/../statistici_data.php");
curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
curl_setopt($curl, CURLOPT_POST, true);
curl_setopt($curl, CURLOPT_POSTFIELDS, $_POST);

$json = curl_exec($curl);
curl_close($curl);

$data = json_decode($json, true);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Statistici PDF</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; }
        h2 { text-align:center; margin-bottom:20px; }
        table { width:100%; border-collapse: collapse; margin-bottom:25px; }
        th, td { border:1px solid #333; padding:6px; }
        th { background:#eee; }
    </style>
</head>
<body>

<h2>Raport Statistici</h2>

<h3>Totaluri</h3>
<table>
    <tr><th>Total KM</th><td><?= number_format($data['totals']['km'],2) ?></td></tr>
    <tr><th>Consum total (L)</th><td><?= number_format($data['totals']['consum'],2) ?></td></tr>
    <tr><th>Consum / 100 km</th><td><?= number_format($data['totals']['consum100'],2) ?></td></tr>
    <tr><th>Număr locații</th><td><?= $data['totals']['locatii'] ?></td></tr>
</table>

<h3>Șoferi</h3>
<table>
    <thead>
        <tr>
            <th>Șofer</th>
            <th>KM</th>
            <th>Consum (L)</th>
            <th>Consum / 100 km</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($data['drivers'] as $d): ?>
        <tr>
            <td><?= htmlspecialchars($d['nume']) ?></td>
            <td><?= number_format($d['km'],2) ?></td>
            <td><?= number_format($d['consum'],2) ?></td>
            <td><?= number_format($d['consum100'],2) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<h3>Camioane</h3>
<table>
    <thead>
        <tr>
            <th>Camion</th>
            <th>KM</th>
            <th>Consum (L)</th>
            <th>Consum / 100 km</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($data['trucks'] as $t): ?>
        <tr>
            <td><?= htmlspecialchars($t['camion']) ?></td>
            <td><?= number_format($t['km'],2) ?></td>
            <td><?= number_format($t['consum'],2) ?></td>
            <td><?= number_format($t['consum100'],2) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<script>
    window.print();
</script>

</body>
</html>
