<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

ob_clean();

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("
    SELECT d.*,
           m.numar_inmatriculare AS camion_nr,
           m.marca AS camion_marca,
           m.model AS camion_model,
           r.numar_inmatriculare AS remorca_nr
    FROM devize d
    LEFT JOIN masini m ON d.masina_id = m.id
    LEFT JOIN remorci r ON d.remorca_id = r.id
    WHERE d.id = ?
    LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$deviz = $stmt->get_result()->fetch_assoc();

if (!$deviz) die("Devizul nu există.");

$linii = $conn->query("SELECT * FROM deviz_linii WHERE deviz_id = " . (int)$id . " ORDER BY nr ASC");

$po_text = "";
if (strtoupper(trim($deviz['client'])) === "FM ROMANIA SRL") {
    $po_text = "
        <div style='margin-top:5px; font-size:13px;'>
            <b>PO NUMBER 3500023753</b><br>
            FM NECESAR FACTURA SERVICE
        </div>
    ";
}

header("Content-Type: text/html; charset=UTF-8");
header("Content-Disposition: inline; filename=deviz_" . $deviz['numar_deviz'] . ".html");
?>
<!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="UTF-8">
<title>Deviz <?= htmlspecialchars($deviz['numar_deviz']) ?></title>

<style>
    body { font-family: Arial, sans-serif; font-size: 12px; margin: 20px; }
    .page { width: 800px; margin: 0 auto; }
    table { border-collapse: collapse; }
    .tbl-header td { border: none; vertical-align: top; }
    .box-label { font-weight: bold; font-size: 12px; padding: 3px 5px; border-bottom: 1px solid #000; }
    .box-content { padding: 5px; min-height: 40px; font-size: 12px; }
    .thin-border { border: 1px solid #000; }
    .mt-5 { margin-top: 5px; } .mt-10 { margin-top: 10px; }
    .mt-15 { margin-top: 15px; } .mt-20 { margin-top: 20px; }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .fw-bold { font-weight: bold; }
    .print-btn { padding: 8px 14px; background: #0d6efd; color: #fff; border-radius: 5px; text-decoration: none; display: inline-block; margin-bottom: 15px; }
    .print-btn:hover { background: #0b5ed7; }
    @media print { .no-print { display: none !important; visibility: hidden !important; } }
</style>
</head>

<body>

<div class="page">

<a href="#" onclick="window.print(); return false;" class="print-btn no-print">
    📄 Printează / Salvează ca PDF
</a>

<table class="tbl-header" width="100%">
    <tr>
        <td width="33%">
            <div style="font-size:13px; font-weight:bold;">
                AUTOTRANSPORT NIS &amp; LECA SRL
            </div>
            <div>J14/505/2017</div>
            <div>RO38299261</div>
            <div>Sfântu Gheorghe, Str. Daliei nr.4</div>
            <div>Jud. Covasna</div>
        </td>

        <td width="34%" class="text-center">
            <img src="/flotatrans/assets/logo.png" style="max-width:200px; height:auto;">
        </td>

        <td width="33%">
            <div style="font-size:13px; font-weight:bold; margin-bottom:3px;">Date vehicul / proprietar:</div>

            <?php
                $marca = $deviz['camion_marca'] ?: "-";
                $model = $deviz['camion_model'] ?: "-";
                $nrAuto = "-";
                if (!empty($deviz['camion_nr'])) $nrAuto = $deviz['camion_nr'];
                if (!empty($deviz['remorca_nr'])) $nrAuto = $deviz['remorca_nr'];
            ?>

            <div><b>Marca, tip:</b> <?= htmlspecialchars($marca . " " . $model) ?></div>
            <div><b>Număr auto:</b> <?= htmlspecialchars($nrAuto) ?></div>
            <div><b>Proprietar:</b> <?= htmlspecialchars($deviz['client']) ?></div>
            <div><b>Adresă proprietar:</b> <?= htmlspecialchars($deviz['client_adresa']) ?></div>
            <div><b>Jud.:</b> <?= htmlspecialchars($deviz['client_judet']) ?></div>
        </td>
    </tr>
</table>

<div class="mt-20" style="font-size:15px; font-weight:bold;">
    Deviz nr. <?= $deviz['numar_deviz'] ?> din <?= date("d.m.Y", strtotime($deviz['data'])) ?>
</div>

<?= $po_text ?>

<table width="100%" class="mt-15">
    <tr>
        <td class="thin-border" width="50%">
            <div class="box-label">Lucrări solicitate de client:</div>
            <div class="box-content"><?= nl2br(htmlspecialchars($deviz['lucrari_solicitate'])) ?></div>
        </td>
        <td class="thin-border" width="50%">
            <div class="box-label">Lucrări propuse de service:</div>
            <div class="box-content"><?= nl2br(htmlspecialchars($deviz['lucrari_propuse'])) ?></div>
        </td>
    </tr>
</table>

<table width="100%" class="mt-10">
    <tr>
        <td class="thin-border">
            <div class="box-label">Piese furnizate de client:</div>
            <div class="box-content"><?= nl2br(htmlspecialchars($deviz['piese_client'])) ?></div>
        </td>
    </tr>
</table>

<table width="100%" class="mt-15 thin-border" cellspacing="0" cellpadding="3">
    <tr style="background:#eee; font-weight:bold; text-align:center;">
        <td class="thin-border" width="30">Nr.</td>
        <td class="thin-border">Denumire lucrare / piesă</td>
        <td class="thin-border" width="40">Cant.</td>
        <td class="thin-border" width="40">UM</td>
        <td class="thin-border" width="80">Preț unitar</td>
        <td class="thin-border" width="90">Valoare piese</td>
        <td class="thin-border" width="80">Manoperă</td>
        <td class="thin-border" width="90">Valoare totală</td>
    </tr>

    <?php while ($l = $linii->fetch_assoc()): ?>
    <tr>
        <td class="thin-border text-center"><?= $l['nr'] ?></td>
        <td class="thin-border"><?= htmlspecialchars($l['denumire']) ?></td>
        <td class="thin-border text-center"><?= $l['buc'] ?></td>
        <td class="thin-border text-center">buc</td>
        <td class="thin-border text-right"><?= number_format($l['pret_unitar'], 2) ?></td>
        <td class="thin-border text-right"><?= number_format($l['valoare_piese'], 2) ?></td>
        <td class="thin-border text-right"><?= number_format($l['manopera'], 2) ?></td>
        <td class="thin-border text-right"><?= number_format($l['total'], 2) ?></td>
    </tr>
    <?php endwhile; ?>
</table>

<table width="100%" class="mt-15">
    <tr>
        <td class="text-right fw-bold" width="70%">Avans:</td>
        <td class="thin-border text-right" width="30%">
            <?= number_format($deviz['avans'], 2) ?> lei
        </td>
    </tr>
    <tr>
        <td class="text-right fw-bold mt-5">Total general:</td>
        <td class="thin-border text-right">
            <b><?= number_format($deviz['total_general'], 2) ?> lei</b>
        </td>
    </tr>
</table>

<table width="100%" class="mt-20">
    <tr>
        <td width="60%"></td>
        <td width="40%" class="text-center">
            <div>Semnătura și ștampila</div>
            <img src="/flotatrans/assets/stampila.png" style="max-width:180px; height:auto;"><br>
            Sfântu Gheorghe, Jud. Covasna
        </td>
    </tr>
</table>

</div>

</body>
</html>
