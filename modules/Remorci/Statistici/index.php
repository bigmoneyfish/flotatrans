<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$remorca_id = (int)($_GET['remorca_id'] ?? 0);
if (!$remorca_id) die("Remorcă invalidă.");

$remorca = $conn->query("SELECT numar_inmatriculare FROM remorci WHERE id=$remorca_id")->fetch_assoc();

$data_start = $_GET['data_start'] ?? '';
$data_end   = $_GET['data_end'] ?? '';

$conditions = ["remorca_id=$remorca_id"];
if ($data_start !== '') {
    $safe = $conn->real_escape_string($data_start);
    $conditions[] = "data_alimentare >= '{$safe}'";
}
if ($data_end !== '') {
    $safe = $conn->real_escape_string($data_end);
    $conditions[] = "data_alimentare <= '{$safe}'";
}
$where = "WHERE " . implode(" AND ", $conditions);

$stats = $conn->query("
    SELECT
        COUNT(*) AS nr_alimentari,
        SUM(cantitate) AS total_cantitate,
        SUM(cantitate * pret) AS cost_total,
        AVG(pret) AS pret_mediu,
        SUM(ore_tk) AS total_ore_tk
    FROM alimentari_remorci
    $where
")->fetch_assoc();

$lista = $conn->query("
    SELECT id, data_alimentare, cantitate, pret, ore_tk
    FROM alimentari_remorci
    $where
    ORDER BY data_alimentare DESC, id DESC
");
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Statistici remorcă</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../../layout/header.php"; ?>

<div class="max-w-5xl mx-auto mt-10 bg-white p-6 rounded shadow">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-xl font-bold">Statistici – <?= htmlspecialchars($remorca['numar_inmatriculare'] ?? '') ?></h1>
        <a href="../list.php" class="px-3 py-2 bg-gray-200 rounded text-xs hover:bg-gray-300">Înapoi</a>
    </div>

    <form method="get" class="bg-gray-50 border rounded p-4 mb-6 text-sm grid grid-cols-1 md:grid-cols-4 gap-3">
        <input type="hidden" name="remorca_id" value="<?= (int)$remorca_id ?>">
        <div>
            <label class="block text-xs font-semibold mb-1 text-gray-600">De la</label>
            <input type="date" name="data_start" value="<?= htmlspecialchars($data_start) ?>" class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1 text-gray-600">Până la</label>
            <input type="date" name="data_end" value="<?= htmlspecialchars($data_end) ?>" class="w-full border rounded px-2 py-1">
        </div>
        <div class="md:col-span-2 flex items-end gap-2">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded text-sm hover:bg-blue-700">Aplică</button>
            <a href="index.php?remorca_id=<?= (int)$remorca_id ?>" class="px-4 py-2 bg-gray-200 rounded text-sm hover:bg-gray-300">Reset</a>
        </div>
    </form>

    <div class="grid grid-cols-1 md:grid-cols-5 gap-4 text-sm mb-6">
        <div class="border p-4 rounded">
            <div class="text-gray-500">Nr. alimentări</div>
            <div class="text-xl font-bold"><?= (int)($stats['nr_alimentari'] ?? 0) ?></div>
        </div>
        <div class="border p-4 rounded">
            <div class="text-gray-500">Cantitate totală (L)</div>
            <div class="text-xl font-bold"><?= number_format((float)($stats['total_cantitate'] ?? 0), 2) ?></div>
        </div>
        <div class="border p-4 rounded">
            <div class="text-gray-500">Cost total (lei)</div>
            <div class="text-xl font-bold"><?= number_format((float)($stats['cost_total'] ?? 0), 2) ?></div>
        </div>
        <div class="border p-4 rounded">
            <div class="text-gray-500">Preț mediu</div>
            <div class="text-xl font-bold"><?= number_format((float)($stats['pret_mediu'] ?? 0), 2) ?></div>
        </div>
        <div class="border p-4 rounded">
            <div class="text-gray-500">Total ore TK</div>
            <div class="text-xl font-bold"><?= number_format((float)($stats['total_ore_tk'] ?? 0), 2) ?></div>
        </div>
    </div>

    <div class="border rounded overflow-x-auto">
        <table class="w-full text-xs">
            <thead class="bg-gray-100">
                <tr>
                    <th class="px-2 py-2 border text-left">Data</th>
                    <th class="px-2 py-2 border text-right">Cantitate</th>
                    <th class="px-2 py-2 border text-right">Preț</th>
                    <th class="px-2 py-2 border text-right">Cost</th>
                    <th class="px-2 py-2 border text-right">Ore TK</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$lista || $lista->num_rows === 0): ?>
                <tr><td colspan="5" class="px-2 py-4 text-center text-gray-500">Nu există alimentări în perioada selectată.</td></tr>
            <?php else: ?>
                <?php while($r = $lista->fetch_assoc()):
                    $cost = (float)$r['cantitate'] * (float)$r['pret'];
                ?>
                    <tr class="border-t">
                        <td class="px-2 py-2 border"><?= htmlspecialchars($r['data_alimentare']) ?></td>
                        <td class="px-2 py-2 border text-right"><?= number_format((float)$r['cantitate'], 2) ?></td>
                        <td class="px-2 py-2 border text-right"><?= number_format((float)$r['pret'], 2) ?></td>
                        <td class="px-2 py-2 border text-right"><?= number_format($cost, 2) ?></td>
                        <td class="px-2 py-2 border text-right"><?= $r['ore_tk'] !== null ? number_format((float)$r['ore_tk'], 2) : '-' ?></td>
                    </tr>
                <?php endwhile; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
