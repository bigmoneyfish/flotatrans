<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$remorca_id = (int)($_GET['remorca_id'] ?? 0);
if (!$remorca_id) die("Remorcă invalidă.");

$remorca = $conn->query("
    SELECT numar_inmatriculare
    FROM remorci
    WHERE id = $remorca_id
")->fetch_assoc();

if (!$remorca) die("Remorca nu există.");

$rows = $conn->query("
    SELECT *
    FROM alimentari_remorci
    WHERE remorca_id = $remorca_id
    ORDER BY data_alimentare DESC
");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Alimentări remorcă</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../../layout/header.php"; ?>

<div class="max-w-5xl mx-auto mt-10 bg-white p-6 rounded shadow">

<div class="flex justify-between items-center mb-4">
    <h1 class="text-xl font-bold">
        Alimentări – <?= htmlspecialchars($remorca['numar_inmatriculare']) ?>
    </h1>

    <a href="add_alimentare.php?remorca_id=<?= $remorca_id ?>"
       class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 text-sm">
       + Adaugă alimentare
    </a>
</div>

<table class="w-full border text-sm">
<thead class="bg-gray-100">
<tr>
    <th class="border px-2 py-1">Data</th>
    <th class="border px-2 py-1 text-right">Cantitate</th>
    <th class="border px-2 py-1 text-right">Preț</th>
    <th class="border px-2 py-1 text-right">Ore TK</th>
    <th class="border px-2 py-1">Acțiuni</th>
</tr>
</thead>
<tbody>
<?php if ($rows->num_rows): ?>
<?php while($r = $rows->fetch_assoc()): ?>
<tr class="border-t hover:bg-gray-50">
    <td class="border px-2 py-1"><?= $r['data_alimentare'] ?></td>
    <td class="border px-2 py-1 text-right"><?= number_format($r['cantitate'],2) ?></td>
    <td class="border px-2 py-1 text-right"><?= number_format($r['pret'],2) ?></td>
    <td class="border px-2 py-1 text-right"><?= number_format($r['ore_tk'],2) ?></td>
    <td class="border px-2 py-1 text-center">
        <a href="edit_alimentare.php?id=<?= $r['id'] ?>"
           class="text-amber-600 hover:underline text-xs">
           Edit
        </a>
        ·
        <a href="delete_alimentare.php?id=<?= $r['id'] ?>"
           onclick="return confirm('Ștergi această alimentare?')"
           class="text-red-600 hover:underline text-xs">
           Delete
        </a>
    </td>
</tr>
<?php endwhile; ?>
<?php else: ?>
<tr>
    <td colspan="5" class="text-center py-4 text-gray-500">
        Nu există alimentări.
    </td>
</tr>
<?php endif; ?>
</tbody>
</table>

</div>
</body>
</html>
