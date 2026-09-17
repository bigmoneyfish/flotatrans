<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$role = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
$isSecretara = ($role === 'secretara');

// doar admin + secretara
if (!$isAdmin && !$isSecretara) {
    die("Acces interzis.");
}

// Șoferi (angajați activi)
$soferi = $conn->query("
    SELECT id, nume
    FROM angajati
    WHERE activ = 1
    ORDER BY nume
");

// Filtre
$data_start   = $_GET['data_start']   ?? '';
$data_end     = $_GET['data_end']     ?? '';
$sofer_id     = $_GET['sofer_id']     ?? 'all';
$tip_cursa    = $_GET['tip_cursa']    ?? 'all';
$doar_ture    = isset($_GET['doar_ture']) ? 1 : 0;
$doar_retur   = isset($_GET['doar_retur']) ? 1 : 0;

// Construim WHERE
$conditions = [];

if ($data_start !== '') {
    $conditions[] = "c.data >= '" . $conn->real_escape_string($data_start) . "'";
}
if ($data_end !== '') {
    $conditions[] = "c.data <= '" . $conn->real_escape_string($data_end) . "'";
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

$whereSql = "";
if (!empty($conditions)) {
    $whereSql = "WHERE " . implode(" AND ", $conditions);
}

// Statistici pe șoferi  ✅ FIX AICI
$sqlStats = "
    SELECT 
        s.id AS sofer_id,
        s.nume AS sofer_nume,
        COUNT(c.id) AS nr_curse,
        SUM(CASE WHEN c.tura_noua = 1 THEN 1 ELSE 0 END) AS nr_ture,
        SUM(c.cursa_extra) AS nr_extra,
        SUM(CASE WHEN c.retur_ambalaje = 1 THEN 1 ELSE 0 END) AS nr_retur_da,
        SUM(CASE WHEN c.retur_ambalaje = 0 THEN 1 ELSE 0 END) AS nr_retur_nu,
        COALESCE(SUM(c.km), 0) AS total_km,
        COALESCE(SUM(c.km_brasov), 0) AS km_brasov,
        COALESCE(SUM(c.km_grila), 0) AS km_grila,
        COALESCE(SUM((c.consum_litri * c.km) / 100), 0) AS total_consum
    FROM curse c
    LEFT JOIN angajati s ON c.sofer_id = s.id
    $whereSql
    GROUP BY s.id, s.nume
    ORDER BY s.nume
";

$rezStats = $conn->query($sqlStats);

// Total general
$total_curse = 0;
$total_ture  = 0;
$total_retur_da = 0;
$total_retur_nu = 0;
$total_km    = 0;
$total_cons  = 0.0;

$rows = [];
if ($rezStats) {
    while ($row = $rezStats->fetch_assoc()) {
        $rows[] = $row;
        $total_curse += (int)$row['nr_curse'];
        $total_ture  += (int)$row['nr_ture'];
        $total_retur_da += (int)$row['nr_retur_da'];
        $total_retur_nu += (int)$row['nr_retur_nu'];
        $total_km    += (float)$row['total_km'];
        $total_cons  += (float)$row['total_consum'];
        $consum_mediu_100 = ($total_km > 0 && $total_cons > 0)
            ? ($total_cons * 100 / $total_km)
            : 0;
    }
}

// medii basic
$medie_km_pe_cursa   = $total_curse > 0 ? $total_km / $total_curse : 0;
$medie_cons_pe_cursa = $total_curse > 0 ? $total_cons / $total_curse : 0;

// Detalii per șofer (luni + listă curse)
$monthlyRows = [];
$curseRows = [];
$selectedSoferName = null;
if ($sofer_id !== '' && $sofer_id !== 'all') {
    $sid = (int)$sofer_id;
    $soferInfo = $conn->query("SELECT nume FROM angajati WHERE id=$sid");
    if ($soferInfo && $soferInfo->num_rows) {
        $selectedSoferName = $soferInfo->fetch_assoc()['nume'];
    }

    $sqlMonthly = "
        SELECT DATE_FORMAT(c.data, '%Y-%m') AS luna,
               COUNT(*) AS nr_curse,
               SUM(CASE WHEN c.retur_ambalaje = 1 THEN 1 ELSE 0 END) AS retur_da,
               SUM(CASE WHEN c.retur_ambalaje = 0 THEN 1 ELSE 0 END) AS retur_nu
        FROM curse c
        $whereSql
        GROUP BY DATE_FORMAT(c.data, '%Y-%m')
        ORDER BY luna DESC
    ";
    $rezM = $conn->query($sqlMonthly);
    if ($rezM) {
        while ($r = $rezM->fetch_assoc()) $monthlyRows[] = $r;
    }

    $sqlCurseList = "
        SELECT c.id, c.data, c.numar_cursa, c.tip_cursa, c.km, c.retur_ambalaje, c.observatii,
               m.numar_inmatriculare AS camion_nr,
               r.numar_inmatriculare AS remorca_nr
        FROM curse c
        LEFT JOIN masini m ON c.camion_id = m.id
        LEFT JOIN remorci r ON c.remorca_id = r.id
        $whereSql
        ORDER BY c.data DESC, c.id DESC
    ";
    $rezC = $conn->query($sqlCurseList);
    if ($rezC) {
        while ($r = $rezC->fetch_assoc()) $curseRows[] = $r;
    }
}


?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Statistici șoferi</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-8 max-w-6xl">

    <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-bold">📊 Statistici șoferi (curse)</h1>
        <a href="list.php" class="px-3 py-1.5 bg-gray-600 text-white text-xs rounded hover:bg-gray-700">
            Înapoi la liste curse
        </a>
    </div>

    <!-- FILTRE -->
    <form method="get" class="bg-white border rounded-lg p-4 mb-6 text-sm grid grid-cols-1 md:grid-cols-4 gap-4">
        <div>
            <label class="block text-xs font-semibold mb-1 text-gray-600">Data început</label>
            <input type="date" name="data_start"
                   value="<?= htmlspecialchars($data_start) ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1 text-gray-600">Data sfârșit</label>
            <input type="date" name="data_end"
                   value="<?= htmlspecialchars($data_end) ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1 text-gray-600">Șofer</label>
            <select name="sofer_id" class="w-full border rounded px-2 py-1">
                <option value="all">Toți</option>
                <?php
                // re-query soferi pentru select (cursor consumat mai sus)
                $soferi2 = $conn->query("
                    SELECT id, nume
                    FROM angajati
                    WHERE activ = 1
                    ORDER BY nume
                ");
                while ($s = $soferi2->fetch_assoc()): ?>
                    <option value="<?= $s['id'] ?>"
                        <?= ($sofer_id == $s['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['nume']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1 text-gray-600">Tip cursă</label>
            <select name="tip_cursa" class="w-full border rounded px-2 py-1">
                <option value="all" <?= $tip_cursa === 'all' ? 'selected' : '' ?>>Toate</option>
                <option value="Brasov" <?= $tip_cursa === 'Brasov' ? 'selected' : '' ?>>Brașov</option>
                <option value="Locala" <?= $tip_cursa === 'Locala' ? 'selected' : '' ?>>Locală</option>
                <option value="Grila"  <?= $tip_cursa === 'Grila'  ? 'selected' : '' ?>>Grilă</option>
            </select>
        </div>

        <div class="flex items-center gap-2">
            <input type="checkbox" id="doar_ture" name="doar_ture" value="1"
                   <?= $doar_ture ? 'checked' : '' ?>>
            <label for="doar_ture" class="text-xs font-semibold text-gray-700">
                Doar curse marcate ca TURĂ nouă
            </label>
        </div>

        <div class="flex items-center gap-2">
            <input type="checkbox" id="doar_retur" name="doar_retur" value="1"
                   <?= $doar_retur ? 'checked' : '' ?>>
            <label for="doar_retur" class="text-xs font-semibold text-gray-700">
                Doar cu retur ambalaje
            </label>
        </div>

        <div class="md:col-span-2 flex items-end gap-3">
            <button type="submit"
                    class="px-4 py-2 bg-blue-600 text-white rounded text-sm hover:bg-blue-700">
                Aplică filtre
            </button>

            <a href="statistici_soferi.php"
               class="px-3 py-2 bg-gray-300 rounded text-xs hover:bg-gray-400">
                Reset filtre
            </a>

            <!-- Export CSV pe baza acestor filtre (după data încărcării / created_at) -->
            <a href="export_statistici_soferi_csv.php?<?= http_build_query($_GET) ?>"
               class="px-3 py-2 bg-green-600 text-white rounded text-xs hover:bg-green-700">
                Export CSV (după data încărcării)
            </a>
        </div>
    </form>

    <!-- CARDURI SUMAR -->
    <div class="grid grid-cols-1 md:grid-cols-6 gap-4 mb-6">
        <div class="bg-white border rounded p-3">
            <div class="text-xs text-gray-500">Total curse</div>
            <div class="text-xl font-bold"><?= (int)$total_curse ?></div>
        </div>
        <div class="bg-white border rounded p-3">
            <div class="text-xs text-gray-500">Total ture</div>
            <div class="text-xl font-bold"><?= (int)$total_ture ?></div>
        </div>
        <div class="bg-white border rounded p-3">
            <div class="text-xs text-gray-500">Total retur DA</div>
            <div class="text-xl font-bold"><?= (int)$total_retur_da ?></div>
        </div>
        <div class="bg-white border rounded p-3">
            <div class="text-xs text-gray-500">Total retur NU</div>
            <div class="text-xl font-bold"><?= (int)$total_retur_nu ?></div>
        </div>
        <div class="bg-white border rounded p-3">
            <div class="text-xs text-gray-500">Total km</div>
            <div class="text-xl font-bold"><?= number_format($total_km, 0) ?> km</div>
        </div>
       <div class="bg-white border rounded p-3">
    <div class="text-xs text-gray-500">Consum mediu</div>
    <div class="text-xl font-bold">
        <?= number_format($consum_mediu_100, 2) ?> L / 100 km
    </div>
</div>    </div>

    <!-- TABEL DETALIAT PE ȘOFERI -->
    <div class="bg-white border rounded-lg overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="bg-gray-100 text-[11px] uppercase text-gray-600">
                <tr>
    <th>Șofer</th>
    <th>Nr. curse</th>
    <th>Nr. ture</th>
    <th>Nr. extra</th>
    <th>Retur DA</th>
    <th>Retur NU</th>
    <th>KM total</th>
    <th>KM Brașov</th>
    <th>KM Grilă</th>
    <th>Total consum (L)</th>
    <th>Consum / 100 km</th>
</tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="11" class="px-2 py-4 text-center text-gray-500">
                        Nu există date pentru filtrele selectate.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $r): 
                    $km = (float)$r['total_km'];
                    $cons = (float)$r['total_consum'];
                    $cons100 = ($km > 0 && $cons > 0) ? ($cons * 100 / $km) : 0;
                ?>
                    <tr class="border-t">
                        <td class="px-2 py-1 border text-left">
                            <?= htmlspecialchars($r['sofer_nume'] ?? 'Nesetat') ?>
                        </td>
                        <td class="px-2 py-1 border text-right"><?= (int)$r['nr_curse'] ?></td>
                        <td class="px-2 py-1 border text-right"><?= (int)$r['nr_ture'] ?></td>
                        <td class="px-2 py-1 border text-right"><?= (int)$r['nr_extra'] ?>
                </td>
                <td class="px-3 py-2 border text-center">
                    <?= (int)$r['nr_retur_da'] ?>
                </td>
                <td class="px-3 py-2 border text-center">
                    <?= (int)$r['nr_retur_nu'] ?></td>
                        <td class="px-2 py-1 border text-right"><?= number_format($km, 0) ?></td>
                        <td class="px-2 py-1 border text-right"><?= number_format((float)$r['km_brasov'], 0) ?></td>
                        <td class="px-2 py-1 border text-right"><?= number_format((float)$r['km_grila'], 0) ?></td>
                        <td class="px-2 py-1 border text-right"><?= number_format($cons, 2) ?></td>
                        <td class="px-2 py-1 border text-right">
                            <?= $cons100 > 0 ? number_format($cons100, 2) : '-' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($sofer_id !== 'all' && $sofer_id !== ''): ?>
    <div class="bg-white border rounded-lg p-4 mt-6">
        <h2 class="text-lg font-bold mb-3">Detalii șofer selectat: <?= htmlspecialchars($selectedSoferName ?? '') ?></h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <h3 class="text-sm font-semibold mb-2">Curse pe luni</h3>
                <table class="w-full text-xs border">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="px-2 py-1 border">Lună</th>
                            <th class="px-2 py-1 border">Total</th>
                            <th class="px-2 py-1 border">Retur DA</th>
                            <th class="px-2 py-1 border">Retur NU</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($monthlyRows as $m): ?>
                        <tr>
                            <td class="px-2 py-1 border"><?= htmlspecialchars($m['luna']) ?></td>
                            <td class="px-2 py-1 border text-center"><?= (int)$m['nr_curse'] ?></td>
                            <td class="px-2 py-1 border text-center"><?= (int)$m['retur_da'] ?></td>
                            <td class="px-2 py-1 border text-center"><?= (int)$m['retur_nu'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($monthlyRows)): ?>
                        <tr><td colspan="4" class="px-2 py-2 border text-center text-gray-500">Nu există curse în perioada selectată.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div>
                <h3 class="text-sm font-semibold mb-2">Total curse în perioada selectată</h3>
                <div class="text-xs text-gray-600">Retur DA: <b><?= (int)$total_retur_da ?></b> · Retur NU: <b><?= (int)$total_retur_nu ?></b> · Total: <b><?= (int)$total_curse ?></b></div>
            </div>
        </div>

        <h3 class="text-sm font-semibold mt-5 mb-2">Lista curselor</h3>
        <div class="overflow-auto">
            <table class="w-full text-xs border">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="px-2 py-1 border">Data</th>
                        <th class="px-2 py-1 border">Camion</th>
                        <th class="px-2 py-1 border">Remorcă</th>
                        <th class="px-2 py-1 border">Nr cursă</th>
                        <th class="px-2 py-1 border">Tip</th>
                        <th class="px-2 py-1 border">Km</th>
                        <th class="px-2 py-1 border">Retur</th>
                        <th class="px-2 py-1 border">Observații</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($curseRows as $cRow): ?>
                    <tr>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($cRow['data']) ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($cRow['camion_nr'] ?? '-') ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($cRow['remorca_nr'] ?? '-') ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($cRow['numar_cursa'] ?? '') ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($cRow['tip_cursa'] ?? '') ?></td>
                        <td class="px-2 py-1 border text-right"><?= number_format((float)$cRow['km'], 2) ?></td>
                        <td class="px-2 py-1 border text-center"><?= ((int)$cRow['retur_ambalaje'] === 1) ? 'DA' : 'NU' ?></td>
                        <td class="px-2 py-1 border"><?= htmlspecialchars($cRow['observatii'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($curseRows)): ?>
                    <tr><td colspan="8" class="px-2 py-2 border text-center text-gray-500">Nu există curse în perioada selectată.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>


</div>

<?php include "../../layout/footer.php"; ?>
</body>
</html>
