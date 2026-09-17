<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("
    SELECT s.*, so.nume, so.cnp
    FROM salarii_soferi s
    LEFT JOIN soferi so ON so.id = s.sofer_id
    WHERE s.id = ? LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$sal = $stmt->get_result()->fetch_assoc();

if (!$sal) die("Salariul nu există.");
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Fluturaș salariu</title>

    <style>
        body {
            font-family: 'Calibri', Arial, sans-serif;
            padding: 40px;
            background: #fff;
            color: #333;
        }

        .document {
            max-width: 750px;
            margin: auto;
            padding: 30px 40px;
            border: 1px solid #bbb;
            border-radius: 8px;
        }

        h2 {
            text-align: center;
            margin-bottom: 25px;
            font-size: 26px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .section-title {
            margin-top: 25px;
            font-size: 18px;
            font-weight: bold;
            border-bottom: 2px solid #333;
            padding-bottom: 5px;
            margin-bottom: 12px;
        }

        .info-row {
            margin-bottom: 8px;
            font-size: 15px;
        }
        .label {
            font-weight: bold;
            display: inline-block;
            width: 180px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            margin-bottom: 25px;
            font-size: 15px;
        }

        table th {
            text-align: left;
            background: #f0f0f0;
            padding: 8px;
            border-bottom: 1px solid #ccc;
        }

        table td {
            padding: 8px;
            border-bottom: 1px solid #eee;
        }

        .totals {
            background: #fafafa;
            font-weight: bold;
            border-top: 2px solid #333;
            font-size: 16px;
        }

        .signature-block {
            margin-top: 40px;
            display: flex;
            justify-content: space-between;
        }

        .signature {
            width: 45%;
            text-align: center;
            margin-top: 30px;
            font-size: 15px;
        }

        .signature-line {
            margin-top: 50px;
            border-top: 1px solid #444;
            width: 100%;
        }
    </style>

</head>

<body onload="window.print()">

<div class="document">

    <h2>Fluturaș de Salariu</h2>

    <!-- DATE ANGAJAT -->
    <div class="section-title">Date Angajat</div>

    <div class="info-row"><span class="label">Nume angajat:</span> <?= $sal['nume'] ?></div>
    <div class="info-row"><span class="label">CNP:</span> <?= $sal['cnp'] ?: '-' ?></div>
    <div class="info-row"><span class="label">Luna salarizare:</span> <?= $sal['luna'] ?></div>

    <!-- DETALII SALARIU -->
    <div class="section-title">Detalii Salariale</div>

    <table>
        <tr>
            <th>Tip Venit</th>
            <th>Valoare (lei)</th>
        </tr>

        <tr>
            <td>Salariu Brut</td>
            <td><?= number_format($sal['valoare_bruta'], 2) ?></td>
        </tr>

        <tr>
            <td>Salariu Net</td>
            <td><?= number_format($sal['valoare_neta'], 2) ?></td>
        </tr>

        <tr>
            <td>Diurnă</td>
            <td><?= number_format($sal['diurna'], 2) ?></td>
        </tr>

        <tr>
            <td>Deduceri</td>
            <td><?= number_format($sal['deduceri'], 2) ?></td>
        </tr>

        <tr>
            <td>Opriri</td>
            <td><?= number_format($sal['opriri'], 2) ?></td>
        </tr>

        <tr class="totals">
            <td>Total încasat</td>
            <td><?= number_format(($sal['valoare_neta'] + $sal['diurna']) - ($sal['deduceri'] + $sal['opriri']), 2) ?> lei</td>
        </tr>
    </table>

    <!-- SEMNĂTURI -->
    <div class="signature-block">
        <div class="signature">
            Semnătura angajat:
            <div class="signature-line"></div>
        </div>

        <div class="signature">
            Semnătura angajator:
            <div class="signature-line"></div>
        </div>
    </div>

</div>

</body>
</html>
