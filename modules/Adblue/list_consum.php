<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$rows = $conn->query("
    SELECT c.id, c.data_consum, c.cantitate, c.masina_id,
           a.id AS alimentare_id, a.pret_litru, a.km_bord,
           m.numar_inmatriculare
    FROM adblue_consum c
    LEFT JOIN alimentari_adblue a ON a.id = c.alimentare_id
    LEFT JOIN masini m ON m.id = c.masina_id
    ORDER BY c.data_consum DESC, c.id DESC
");

$st = $conn->query("
    SELECT
        (SELECT COALESCE(SUM(cantitate),0) FROM adblue_stoc) -
        (SELECT COALESCE(SUM(cantitate),0) FROM adblue_consum)
        AS stoc
")->fetch_assoc();
$stoc_total = $st['stoc'];
?>
<!DOCTYPE html>
<html>
<head>
<title>Alimentări AdBlue</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

<h1 class="text-3xl font-bold mb-4">🔵 Alimentări AdBlue</h1>

<div class="bg-white p-4 rounded shadow mb-6 border border-blue-300">
    <h2 class="text-xl font-semibold mb-1">Stoc disponibil</h2>
    <p class="text-2xl text-blue-700 font-bold">
        <?= number_format($stoc_total, 2) ?> litri
    </p>
</div>

<a href="/flotatrans/Adblue/add_adblue"
   class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 mb-6 inline-block">
    + Consum AdBlue (scade din stoc)
</a>

<div class="bg-white shadow rounded-lg overflow-x-auto">
<table class="min-w-full text-sm">
<thead class="bg-gray-200">
    <tr>
        <th class="p-3">Data</th>
        <th class="p-3">Mașină</th>
        <th class="p-3">Litri</th>
        <th class="p-3">Preț/L</th>
        <th class="p-3">Total</th>
        <th class="p-3">Km</th>
        <th class="p-3 text-center">Acțiuni</th>
    </tr>
</thead>

<tbody class="divide-y">
<?php if ($rows->num_rows === 0): ?>
    <tr><td colspan="7" class="p-4 text-center text-gray-500">Niciun consum înregistrat.</td></tr>
<?php else: while ($c = $rows->fetch_assoc()): ?>
<tr class="hover:bg-gray-50">
    <td class="p-3"><?= htmlspecialchars($c['data_consum']) ?></td>
    <td class="p-3 font-semibold"><?= htmlspecialchars($c['numar_inmatriculare'] ?? '-') ?></td>
    <td class="p-3"><?= number_format($c['cantitate'], 2) ?> L</td>
    <td class="p-3"><?= $c['pret_litru'] ? number_format($c['pret_litru'], 2) . ' lei' : '-' ?></td>
    <td class="p-3 font-bold text-blue-700">
        <?= $c['pret_litru'] ? number_format($c['cantitate'] * $c['pret_litru'], 2) . ' lei' : '-' ?>
    </td>
    <td class="p-3"><?= $c['km_bord'] ? number_format($c['km_bord']) . ' km' : '-' ?></td>

    <td class="p-3 text-center">
        <?php if ($c['alimentare_id']): ?>
        <a class="text-blue-600 hover:underline mr-2"
           href="/flotatrans/Alimentari/edit_adblue?id=<?= $c['alimentare_id'] ?>">Editează</a>

        <a class="text-red-600 hover:underline"
           href="/flotatrans/Alimentari/delete_adblue?id=<?= $c['alimentare_id'] ?>"
           onclick="return confirm('Ștergi consumul? Cantitatea va reveni în stoc.')">Șterge</a>
        <?php else: ?>
            -
        <?php endif; ?>
    </td>
</tr>
<?php endwhile; endif; ?>
</tbody>
</table>
</div>

</body>
</html>
