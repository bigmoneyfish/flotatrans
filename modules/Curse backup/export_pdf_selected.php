<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$ids = $_POST['ids'] ?? '';
if (!$ids) die("Nimic selectat.");

$idList = implode(",", array_map('intval', explode(",", $ids)));

$sql = "
    SELECT c.*, s.nume AS sofer, m.numar_inmatriculare AS camion
    FROM curse c
    LEFT JOIN soferi s ON c.sofer_id = s.id
    LEFT JOIN masini m ON c.camion_id = m.id
    WHERE c.id IN ($idList)
    ORDER BY c.data DESC
";

$rez = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="UTF-8">
<title>Export curse selectate</title>

<style>
body {
    font-family: DejaVu Sans, Arial, sans-serif;
    margin: 40px;
    background: #f5f5f5;
}
#container {
    background: white;
    padding: 25px 35px;
    border-radius: 10px;
}
h1 {
    text-align: center;
    margin-bottom: 25px;
    font-size: 26px;
}
table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 15px;
}
th {
    background: #003366;
    color: white;
    padding: 8px;
    font-size: 14px;
    border: 1px solid #ccc;
}
td {
    padding: 7px;
    font-size: 13px;
    border: 1px solid #ddd;
}
tr:nth-child(even) {
    background: #f0f6ff;
}

@media print {
    body { background: white; margin: 0; }
    #container { box-shadow: none; }
    #printBtn { display: none; }
}
</style>

</head>
<body>

<div id="container">

<button id="printBtn" onclick="window.print()" 
style="float:right; padding:8px 16px; background:#0A66C2; color:white; border:none; border-radius:6px; cursor:pointer;">
🖨 Printează / PDF
</button>

<h1>Raport curse selectate</h1>

<table>
<thead>
<tr>
    <th>Data</th><th>Zi încărcare</th><th>Ora încărcare stabilită</th><th>Data&ora încărcare</th>
    <th>Șofer</th>
    <th>Camion</th>
    <th>Client</th>
    <th>Km</th>
    <th>Încasare</th>
    <th>Cheltuieli</th>
</tr>
</thead>
<tbody>
<?php while ($r = $rez->fetch_assoc()): ?>
<tr>
    <td><?= $r['data'] ?></td>
    <td><?= $r['sofer'] ?></td>
    <td><?= $r['camion'] ?></td>
    <td><?= $r['client'] ?></td>
    <td><?= $r['km'] ?> km</td>
    <td><b><?= number_format($r['incasare'],2) ?> lei</b></td>
    <td><?= number_format($r['cheltuieli_suplimentare'],2) ?> lei</td>
</tr>
<?php endwhile; ?>
</tbody>
</table>

</div>
</body>
</html>
