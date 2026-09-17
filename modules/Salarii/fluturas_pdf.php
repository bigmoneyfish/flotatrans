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

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM salarii WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$sal = $stmt->get_result()->fetch_assoc();
if (!$sal) die("Salariul nu exista.");

function getNumePersoana($conn, $key) {
    if (strpos($key, "SOF-") === 0) {
        $id = intval(str_replace("SOF-", "", $key));
        $r  = $conn->query("SELECT nume FROM soferi WHERE id=$id")->fetch_assoc();
        return $r['nume'] ?? "Sofer sters";
    }
    if (strpos($key, "ANG-") === 0) {
        $id = intval(str_replace("ANG-", "", $key));
        $r  = $conn->query("SELECT nume FROM angajati WHERE id=$id")->fetch_assoc();
        return $r['nume'] ?? "Angajat sters";
    }
    return "Necunoscut";
}

function dataRo($date) {
    if (!$date) return '';
    $ts = strtotime($date);
    return $ts ? date('d.m.Y', $ts) : $date;
}

$nume = getNumePersoana($conn, $sal['sofer_id']);

$mod_text = ['bt' => 'BT', 'banca' => 'Banca', 'numerar' => 'Numerar'];
function modLabel($mod, $data, $arr) {
    $txt = $arr[$mod] ?? '';
    if (!$txt) return '-';
    return $txt . ($data ? ' / ' . dataRo($data) : '');
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Fluturas salariu</title>
<style>
body { font-family: Arial, sans-serif; margin: 40px; color: #222; }
.header { text-align: center; margin-bottom: 25px; }
.header img { width: 170px; margin-bottom: 10px; }
.company-box { text-align: center; background: #f4f4f4; padding: 10px; border-radius: 8px; font-size: 14px; }
.title { text-align: center; font-size: 22px; font-weight: bold; margin: 25px 0 20px; }
table.salary { width: 100%; border-collapse: collapse; margin-top: 15px; }
table.salary th { background: #1976d2; color: white; padding: 10px; text-align: left; font-size: 15px; }
table.salary td { padding: 10px; border-bottom: 1px solid #ddd; font-size: 15px; }
.label { width: 50%; font-weight: bold; }
.total { background: #e9f2ff; font-weight: bold; }
.paid-row { background: #ecfdf5; }
.not-paid-row { background: #f9fafb; }
.avans-row { background: #fff8e1; }
.status-ok { display: inline-block; padding: 3px 10px; border-radius: 999px; background: #dcfce7; color: #166534; font-weight: bold; font-size: 12px; }
.status-no { display: inline-block; padding: 3px 10px; border-radius: 999px; background: #fee2e2; color: #991b1b; font-weight: bold; font-size: 12px; }
.stampila { text-align: center; margin-top: 40px; }
.stampila img { width: 200px; opacity: 0.9; }
.no-print { display: inline-block; padding: 10px 20px; background: #1976d2; color: white; border-radius: 6px; margin-bottom: 20px; cursor: pointer; border: 0; }
@media print { .no-print { display: none !important; } body { margin: 24px; } }
</style>
</head>
<body>

<button class="no-print" onclick="window.print()">Printeaza / Salveaza PDF</button>

<div class="header">
    <img src="/flotatrans/assets/logo.png">
    <div class="company-box">
        <b>AUTOTRANSPORT NIS&LECA S.R.L.</b><br>
        Sfantu Gheorghe, Romania<br>
        CIF: 38299261 &bull; Nr. Reg: J14/505/2017
    </div>
</div>

<div class="title">Fluturas de salariu &ndash; <?= htmlspecialchars($sal['luna']) ?></div>

<table class="salary">
<tr><th colspan="2">Date angajat</th></tr>
<tr><td class="label">Angajat</td><td><?= htmlspecialchars($nume) ?></td></tr>
<tr><td class="label">Luna</td><td><?= htmlspecialchars($sal['luna']) ?></td></tr>

<tr><th colspan="2">Detalii salariu</th></tr>

<tr>
    <td class="label">Salariu total</td>
    <td><?= number_format($sal['salariu_brut'], 2) ?> lei</td>
</tr>

<tr>
    <td class="label">Salariu net</td>
    <td>
        <?= number_format($sal['sporuri'], 2) ?> lei
        &nbsp; <small><?= htmlspecialchars(modLabel($sal['salariu_net_mod'] ?? '', $sal['salariu_net_data'] ?? '', $mod_text)) ?></small>
    </td>
</tr>

<tr>
    <td class="label">Diurna</td>
    <td>
        <?= number_format($sal['salariu_net'], 2) ?> lei
        &nbsp; <small><?= htmlspecialchars(modLabel($sal['diurna_mod'] ?? '', $sal['diurna_data'] ?? '', $mod_text)) ?></small>
    </td>
</tr>

<?php if (($sal['avans'] ?? 0) > 0): ?>
<tr class="avans-row">
    <td class="label">Avans<?= !empty($sal['avans_explicatii']) ? ' (' . htmlspecialchars($sal['avans_explicatii']) . ')' : '' ?></td>
    <td>
        <?= number_format($sal['avans'], 2) ?> lei
        &nbsp; <small><?= htmlspecialchars(modLabel($sal['avans_mod'] ?? '', $sal['avans_data'] ?? '', $mod_text)) ?></small>
    </td>
</tr>
<?php endif; ?>

<tr class="total">
    <td class="label">Rest de plata</td>
    <td><?= !empty($sal['total_achitat']) ? 'Platit' : number_format($sal['total'], 2) . ' lei' ?></td>
</tr>

<?php if (!empty($sal['total_achitat'])): ?>
<tr class="paid-row">
    <td class="label">Achitat rest de plata</td>
    <td><span class="status-ok">Da</span></td>
</tr>
<tr class="paid-row">
    <td class="label">Modalitate plata</td>
    <td><?= htmlspecialchars($mod_text[$sal['total_achitat_mod'] ?? ''] ?? '-') ?></td>
</tr>
<tr class="paid-row">
    <td class="label">Data platii</td>
    <td><?= htmlspecialchars(dataRo($sal['total_achitat_data'] ?? '')) ?></td>
</tr>
<?php else: ?>
<tr class="not-paid-row">
    <td class="label">Achitat rest de plata</td>
    <td><span class="status-no">Nu</span></td>
</tr>
<?php endif; ?>
</table>

<div class="stampila">
    <img src="/flotatrans/assets/stampila.png">
</div>

</body>
</html>
