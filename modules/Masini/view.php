<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("SELECT * FROM masini WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$camion = $stmt->get_result()->fetch_assoc();

if (!$camion) die("Camionul nu există.");

//
// Filtru perioadă
//
$start = $_GET['start'] ?? date("Y-m-01");
$end   = $_GET['end']   ?? date("Y-m-t");

//
// Alimentări carburant
//
$qCarb = $conn->query("
    SELECT *
    FROM alimentari_carburant
    WHERE masina_id = $id
      AND data_alimentare BETWEEN '$start' AND '$end'
    ORDER BY data_alimentare ASC, km_bord ASC
");

//
// Calcul consum între alimentări
//
$prev_km = null;
$consum_points = [];
$sum_consum = 0;
$nr_segmente = 0;

$total_litri = 0;
$total_cost = 0;

while ($r = $qCarb->fetch_assoc()) {

    $litri = (float)$r['litri'];
    $km    = (float)$r['km_bord'];

    $total_litri += $litri;
    $total_cost  += $litri * (float)$r['pret_litru'];

    if ($prev_km !== null && $km > $prev_km) {

        $dist = $km - $prev_km;

        if ($dist > 0) {
            $cons = round(($litri * 100) / $dist, 2);

            if ($cons > 0 && $cons < 100) {
                $sum_consum += $cons;
                $nr_segmente++;
                $consum_points[] = [
                    "data" => $r['data_alimentare'],
                    "cons" => $cons
                ];
            }
        }
    }

    $prev_km = $km;
}

$consum_intre_alimentari = $nr_segmente ? round($sum_consum / $nr_segmente, 2) : 0;

//
// Consum pe baza km curse
//
$sql_km_curse = "
    SELECT SUM(km) AS km
    FROM curse
    WHERE camion_id = $id
      AND status='confirmata'
      AND data BETWEEN '$start' AND '$end'
";

$km_curse = $conn->query($sql_km_curse)->fetch_assoc()['km'] ?? 0;

$consum_pe_curse = ($km_curse > 0 && $total_litri > 0)
    ? round(($total_litri * 100) / $km_curse, 2)
    : 0;

//
// Consum combinat
//
if ($consum_pe_curse > 0 && $consum_intre_alimentari > 0) {
    $consum_total = round(($consum_pe_curse + $consum_intre_alimentari) / 2, 2);
} elseif ($consum_intre_alimentari > 0) {
    $consum_total = $consum_intre_alimentari;
} else {
    $consum_total = $consum_pe_curse;
}

//
// Cost carburant pe km
//
$cost_km = ($km_curse > 0 && $total_cost > 0)
    ? round($total_cost / $km_curse, 3)
    : 0;

// Daune + CMR
$daune_rs = $conn->query("
    SELECT *
    FROM daune_masini
    WHERE masina_id = $id
    ORDER BY data_daunei DESC, id DESC
");

$cmr_rs = $conn->query("
    SELECT *
    FROM asigurare_cmr
    WHERE masina_id = $id
    ORDER BY data_end DESC, id DESC
");

//
// Valoare leasing pe perioadă (aceeași formulă de amortizare ca în dashboard-ul financiar)
//
require_once "../Dashboard/lib.php";

$esc_start = $conn->real_escape_string($start);
$esc_end   = $conn->real_escape_string($end);

$chkTvaDoc = $conn->query("SHOW COLUMNS FROM documente LIKE 'are_tva'");
$tvaSelect = ($chkTvaDoc && $chkTvaDoc->num_rows > 0) ? ", are_tva, valoare_cu_tva" : "";

$leasing_total = 0.0;
$lq = $conn->query("
    SELECT valoare, data_inceput, data_expirare$tvaSelect
    FROM documente
    WHERE masina_id = $id
      AND tip = 'leasing'
      AND activ = 1
      AND valoare > 0
      AND data_inceput IS NOT NULL AND data_expirare IS NOT NULL
      AND data_inceput <= '$esc_end' AND data_expirare >= '$esc_start'
");
if ($lq) while ($ld = $lq->fetch_assoc()) {
    $valDoc = !empty($ld['are_tva']) ? (float)($ld['valoare_cu_tva'] ?? $ld['valoare']) : (float)$ld['valoare'];
    $leasing_total += dash_calc_amortizare($ld['data_inceput'], $ld['data_expirare'], $valDoc, $start, $end);
}

//
// Documente din modulul Documente (RCA, ITP, leasing etc.) asociate acestei mașini
//
$docs_masina_rs = $conn->query("
    SELECT d.*,
           CASE WHEN d.data_expirare IS NULL THEN 999999
                ELSE DATEDIFF(d.data_expirare, CURDATE()) END AS zile_ramase
    FROM documente d
    WHERE d.masina_id = $id
    ORDER BY zile_ramase ASC, d.id DESC
");
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Camion <?= $camion['numar_inmatriculare'] ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-6 md:mt-10 max-w-6xl px-4">

    <h1 class="text-2xl md:text-3xl font-bold mb-6">
        Camion: <?= htmlspecialchars($camion['numar_inmatriculare']) ?>
    </h1>

    <!-- DETALII CAMION -->
    <div class="bg-white shadow p-4 md:p-6 rounded-lg mb-6 md:mb-10">
        <h2 class="text-xl font-semibold mb-4">Detalii generale</h2>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 md:gap-6 text-base md:text-lg">
            <div><b>Marcă:</b> <?= htmlspecialchars($camion['marca']) ?></div>
            <div><b>Model:</b> <?= htmlspecialchars($camion['model']) ?></div>

            <div><b>Serie șasiu:</b> <?= $camion['vin'] ? htmlspecialchars($camion['vin']) : "-" ?></div>
            <div><b>Tip proprietate:</b> <?= ucfirst($camion['tip_proprietate']) ?></div>

            <div><b>Km actuali:</b> <?= number_format($camion['km_curenti']) ?> km</div>
            <div><b>Intrare parc:</b> <?= htmlspecialchars($camion['data_intrare_parc']) ?></div>

            <div><b>Contract expiră:</b>
                <?= ($camion['tip_proprietate'] != "propriu") ? ($camion['data_contract_expira'] ?: "-") : "-" ?>
            </div>
        </div>
    </div>

    <!-- DOCUMENTE AUTO -->
    <div class="bg-white shadow p-4 md:p-6 rounded-lg mb-6 md:mb-10">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-xl font-semibold">Documente auto</h2>
        </div>

        <!-- Butoane documente (upload / download) -->
        <div class="flex flex-wrap gap-2 mb-6">
            <?php
            $btn_documente = [
                "talon"          => "Talon",
                "civ"            => "CIV",
                "rca"            => "RCA",
                "tahograf"       => "Verificare Taho",
                "copie_conforma" => "Copie Conformă",
            ];
            foreach ($btn_documente as $catKey => $catLbl):
            ?>
                <a href="/flotatrans/Files/index?type=masini&id=<?= $id ?>&cat=<?= $catKey ?>"
                   class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 text-sm">
                    📄 <?= $catLbl ?>
                </a>
            <?php endforeach; ?>

            <a href="/flotatrans/Files/index?type=masini&id=<?= $id ?>"
               class="bg-gray-600 text-white px-4 py-2 rounded hover:bg-gray-700 text-sm">
                Toate documentele
            </a>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 gap-3 md:gap-6 text-sm md:text-base">

            <div>
                <b>ITP expiră la:</b><br>
                <?= $camion['itp_expira'] ?: "-" ?>
            </div>

            <div>
                <b>RCA expiră la:</b><br>
                <?= $camion['rca_expira'] ?: "-" ?>
            </div>

            <div>
                <b>Rovinietă expiră la:</b><br>
                <?= $camion['rovinieta_expira'] ?: "-" ?>
            </div>

            <div>
                <b>CASCO expiră la:</b><br>
                <?= $camion['casco_expira'] ?: "-" ?>
            </div>

            <div>
                <b>Copie conformă expiră la:</b><br>
                <?= $camion['copie_conforma_expira'] ?: "-" ?>
            </div>

            <div>
                <b>Tahograf expiră la:</b><br>
                <?= $camion['tahograf_expira'] ?: "-" ?>
            </div>

            <div>
                <b>Autorizație DN1 expiră la:</b><br>
                <?= $camion['autorizatie_dn1_expira'] ?: "-" ?>
            </div>

        </div>

        <!-- DOCUMENTE ÎNREGISTRATE (modulul Documente) -->
        <div class="mt-6 border-t pt-4">
            <div class="flex flex-wrap justify-between items-center gap-2 mb-3">
                <h3 class="text-lg font-semibold">Documente înregistrate</h3>
                <a href="/flotatrans/Documente/add"
                   class="bg-green-600 text-white px-3 py-1 rounded hover:bg-green-700 text-sm">
                    + Adaugă document
                </a>
            </div>

            <?php if ($docs_masina_rs && $docs_masina_rs->num_rows > 0): ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm border">
                        <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                            <tr>
                                <th class="p-2 text-left">Tip</th>
                                <th class="p-2 text-left">Nr document</th>
                                <th class="p-2 text-left">Emitent</th>
                                <th class="p-2 text-right">Valoare</th>
                                <th class="p-2 text-left">Expiră la</th>
                                <th class="p-2 text-center">Acțiuni</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                        <?php while ($dm = $docs_masina_rs->fetch_assoc()):
                            $zile = (int)$dm['zile_ramase'];
                            if     ($zile <= 1)  $rowColor = "bg-red-200";
                            elseif ($zile <= 7)  $rowColor = "bg-red-100";
                            elseif ($zile <= 30) $rowColor = "bg-yellow-100";
                            else                 $rowColor = "";

                            $valAfisata = !empty($dm['are_tva']) && !empty($dm['valoare_cu_tva'])
                                ? $dm['valoare_cu_tva'] : $dm['valoare'];
                        ?>
                            <tr class="hover:bg-gray-50 <?= $rowColor ?>">
                                <td class="p-2 font-semibold whitespace-nowrap"><?= strtoupper(htmlspecialchars($dm['tip'])) ?></td>
                                <td class="p-2"><?= htmlspecialchars($dm['numar_document'] ?: "-") ?></td>
                                <td class="p-2"><?= htmlspecialchars($dm['emitent'] ?: "-") ?></td>
                                <td class="p-2 text-right whitespace-nowrap">
                                    <?= $valAfisata > 0 ? number_format($valAfisata, 2) . " lei" : "-" ?>
                                </td>
                                <td class="p-2 whitespace-nowrap"><?= $dm['data_expirare'] ?: "-" ?></td>
                                <td class="p-2 text-center whitespace-nowrap space-x-2">
                                    <a href="/flotatrans/Files/index?type=documente&id=<?= $dm['id'] ?>"
                                       class="text-purple-600 hover:underline text-xs font-bold">Fișiere</a>
                                    <a href="/flotatrans/Documente/edit?id=<?= $dm['id'] ?>"
                                       class="text-blue-600 hover:underline text-xs">Editează</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-gray-600 italic text-sm">Nu există documente înregistrate pentru această mașină.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- DAUNE + CMR -->
    <div class="bg-white shadow p-4 md:p-6 rounded-lg mb-6 md:mb-10">

        <div class="flex flex-wrap justify-between items-center gap-2 mb-4">
            <h2 class="text-xl font-semibold">Daune & Asigurare CMR</h2>

            <div class="flex flex-wrap gap-2">
                <a href="/flotatrans/modules/Masini/daune_add.php?masina_id=<?= $id ?>"
                   class="bg-red-600 text-white px-3 py-1 rounded hover:bg-red-700 text-sm">
                    + Adaugă daună
                </a>

                <a href="/flotatrans/modules/Masini/cmr_add.php?masina_id=<?= $id ?>"
                   class="bg-blue-600 text-white px-3 py-1 rounded hover:bg-blue-700 text-sm">
                    + Adaugă CMR
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

            <!-- DAUNE -->
            <div>
                <h3 class="text-lg font-semibold mb-2">Daune RCA / CASCO</h3>

                <?php if ($daune_rs->num_rows > 0): ?>
                    <div class="overflow-x-auto">
                    <table class="w-full text-sm border text-center">
                        <thead class="bg-gray-200 text-gray-700">
                            <tr>
                                <th class="p-2">Tip</th>
                                <th class="p-2">Data</th>
                                <th class="p-2">Valoare</th>
                                <th class="p-2">Status</th>
                                <th class="p-2">Acțiuni</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php while ($d = $daune_rs->fetch_assoc()): ?>
                            <tr class="border-b hover:bg-gray-50">
                                <td class="p-2"><?= htmlspecialchars($d['tip']) ?></td>
                                <td class="p-2"><?= htmlspecialchars($d['data_daunei']) ?></td>
                                <td class="p-2"><?= $d['valoare'] ? number_format($d['valoare'],2)." lei" : "-" ?></td>
                                <td class="p-2"><?= ucfirst($d['status']) ?></td>
                                <td class="p-2 space-x-2">
                                    <a href="/flotatrans/modules/Masini/daune_view.php?id=<?= $d['id'] ?>"
                                       class="text-blue-600 hover:underline text-xs">
                                       Detalii
                                    </a>
                                    <a href="/flotatrans/modules/Masini/daune_edit.php?id=<?= $d['id'] ?>"
                                       class="text-indigo-600 hover:underline text-xs">
                                       Editează
                                    </a>
                                    <a href="/flotatrans/modules/Masini/daune_delete.php?id=<?= $d['id'] ?>"
                                       onclick="return confirm('Ștergi această daună?')"
                                       class="text-red-600 hover:underline text-xs">
                                       Șterge
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                    </div>
                <?php else: ?>
                    <p class="text-gray-600 italic">Nu există daune înregistrate pentru acest camion.</p>
                <?php endif; ?>
            </div>

            <!-- CMR -->
            <div>
                <h3 class="text-lg font-semibold mb-2">Asigurări CMR</h3>

                <?php if ($cmr_rs->num_rows > 0): ?>
                    <div class="overflow-x-auto">
                    <table class="w-full text-sm border text-center">
                        <thead class="bg-gray-200 text-gray-700">
                            <tr>
                                <th class="p-2">Perioadă</th>
                                <th class="p-2">Valoare</th>
                                <th class="p-2">Nr. poliță</th>
                                <th class="p-2">Acțiuni</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php while ($c = $cmr_rs->fetch_assoc()): ?>
                            <tr class="border-b hover:bg-gray-50">
                                <td class="p-2">
                                    <?= htmlspecialchars($c['data_start']) ?> → <?= htmlspecialchars($c['data_end']) ?>
                                </td>
                                <td class="p-2"><?= number_format($c['valoare'],2) ?> lei</td>
                                <td class="p-2"><?= htmlspecialchars($c['nr_polita'] ?: "-") ?></td>
                                <td class="p-2 space-x-2">
                                    <a href="/flotatrans/modules/Masini/cmr_view.php?id=<?= $c['id'] ?>"
                                       class="text-blue-600 hover:underline text-xs">
                                       Detalii
                                    </a>
                                    <a href="/flotatrans/modules/Masini/cmr_edit.php?id=<?= $c['id'] ?>"
                                       class="text-indigo-600 hover:underline text-xs">
                                       Editează
                                    </a>
                                    <a href="/flotatrans/modules/Masini/cmr_delete.php?id=<?= $c['id'] ?>"
                                       onclick="return confirm('Ștergi această poliță CMR?')"
                                       class="text-red-600 hover:underline text-xs">
                                       Șterge
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                    </div>
                <?php else: ?>
                    <p class="text-gray-600 italic">Nu există asigurări CMR înregistrate pentru acest camion.</p>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <!-- FILTRE CONSUM -->
    <form method="GET" class="bg-white shadow p-4 md:p-5 rounded mb-6 md:mb-8 flex flex-wrap gap-3 md:gap-4 items-end w-full md:w-fit">
        <input type="hidden" name="id" value="<?= $id ?>">

        <div>
            <label class="font-semibold">De la:</label>
            <input type="date" name="start" value="<?= $start ?>" class="border p-2 rounded">
        </div>

        <div>
            <label class="font-semibold">Până la:</label>
            <input type="date" name="end" value="<?= $end ?>" class="border p-2 rounded">
        </div>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Aplică
        </button>
    </form>

    <!-- CARDURI CONSUM -->
    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 md:gap-6 mb-6 md:mb-10">

        <div class="bg-white shadow p-4 md:p-6 rounded-lg border-l-4 border-indigo-600">
            <h2 class="text-xl font-semibold mb-2">Valoare leasing (perioadă)</h2>
            <p class="text-2xl md:text-3xl font-bold">
                <?= $leasing_total > 0 ? number_format($leasing_total, 2) . " lei" : "-" ?>
            </p>
            <p class="text-gray-500 text-sm mt-2">
                <?= htmlspecialchars($start) ?> → <?= htmlspecialchars($end) ?><br>
                Amortizat pe perioadă, aceeași formulă ca în dashboard-ul financiar.
            </p>
        </div>

        <div class="bg-white shadow p-4 md:p-6 rounded-lg">
            <h2 class="text-xl font-semibold mb-2">Consum între alimentări</h2>
            <p class="text-2xl md:text-3xl font-bold">
                <?= $consum_intre_alimentari ?: "-" ?> L/100km
            </p>
        </div>

        <div class="bg-white shadow p-4 md:p-6 rounded-lg">
            <h2 class="text-xl font-semibold mb-2">Consum pe curse</h2>
            <p class="text-2xl md:text-3xl font-bold">
                <?= $consum_pe_curse ?: "-" ?> L/100km
            </p>
        </div>

        <div class="bg-white shadow p-4 md:p-6 rounded-lg">
            <h2 class="text-xl font-semibold mb-2">Consum combinat</h2>
            <p class="text-2xl md:text-3xl font-bold">
                <?= $consum_total ?: "-" ?> L/100km
            </p>

            <hr class="my-2">
            <p class="text-gray-700">
                Cost carburant / km: <b><?= $cost_km ?: "-" ?> lei/km</b><br>
                Litri perioadă: <b><?= $total_litri ?> L</b><br>
                Cost total: <b><?= number_format($total_cost,2) ?> lei</b>
            </p>
        </div>

    </div>

    <!-- GRAFIC -->
    <div class="bg-white shadow p-6 rounded-lg mb-10">
        <h2 class="text-xl font-semibold mb-4">Evoluție consum L/100km</h2>

        <canvas id="chartCons"></canvas>
    </div>

<script>
const labels = [<?php foreach($consum_points as $c) echo "'".$c['data']."'," ?>];
const values = [<?php foreach($consum_points as $c) echo $c['cons']."," ?>];

new Chart(document.getElementById('chartCons'), {
    type: 'line',
    data: {
        labels: labels,
        datasets: [{
            label: "Consum L/100km",
            data: values,
            borderWidth: 2,
            borderColor: "rgb(37,99,235)",
            backgroundColor: "rgba(37,99,235,0.2)",
            tension: 0.3
        }]
    }
});
</script>

    <!-- ALIMENTĂRI -->
    <div class="bg-white shadow p-6 rounded-lg mb-10">
        <h2 class="text-xl font-semibold mb-4">Alimentări carburant</h2>

        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-200">
                <tr>
                    <th class="p-2">Data</th>
                    <th class="p-2">Km bord</th>
                    <th class="p-2">Litri</th>
                    <th class="p-2">Preț/litru</th>
                    <th class="p-2">Total</th>
                </tr>
            </thead>
            <tbody>

            <?php
            $qCarb->data_seek(0);
            while($r = $qCarb->fetch_assoc()):
            ?>
                <tr class="border-b">
                    <td class="p-2"><?= $r['data_alimentare'] ?></td>
                    <td class="p-2"><?= $r['km_bord'] ?></td>
                    <td class="p-2"><?= $r['litri'] ?> L</td>
                    <td class="p-2"><?= $r['pret_litru'] ?> lei</td>
                    <td class="p-2"><?= number_format($r['litri'] * $r['pret_litru'], 2) ?> lei</td>
                </tr>
            <?php endwhile; ?>

            </tbody>
        </table>
        </div>
    </div>

</div>

</body>
</html>
