<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

function facturaTotals(array $f): array {
    $baza = (float)($f['total'] ?? 0);
    $areTva = !empty($f['are_tva']) ? 1 : 0;
    $cotaTva = isset($f['cota_tva']) ? (float)$f['cota_tva'] : 19.0;
    $valoareTva = isset($f['valoare_tva']) && $f['valoare_tva'] !== null
        ? (float)$f['valoare_tva']
        : ($areTva ? round($baza * $cotaTva / 100, 2) : 0.0);
    $totalCuTva = isset($f['total_cu_tva']) && $f['total_cu_tva'] !== null
        ? (float)$f['total_cu_tva']
        : round($baza + $valoareTva, 2);
    return [$baza, $valoareTva, $totalCuTva, $areTva];
}

$cats = $conn->query("SELECT * FROM birocratie_categorii ORDER BY nume ASC");
$where = "1";

if (!empty($_GET['categorie_id'])) {
    $cat = (int)$_GET['categorie_id'];
    $where .= " AND f.categorie_id = $cat";
}

if (!empty($_GET['search'])) {
    $s = $conn->real_escape_string($_GET['search']);
    $where .= " AND f.nume LIKE '%$s%'";
}

$sql = "
    SELECT f.*, c.nume AS categorie
    FROM facturi f
    LEFT JOIN birocratie_categorii c ON f.categorie_id = c.id
    WHERE $where
    ORDER BY f.data_factura DESC, f.id DESC
";

$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Facturi</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Facturi</h1>

        <div class="flex gap-3">
            <a href="/flotatrans/modules/Facturi/categorii.php"
               class="bg-purple-600 text-white px-4 py-2 rounded hover:bg-purple-700">
               Categorii
            </a>

            <a href="/flotatrans/modules/Facturi/add.php"
               class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
               + Adaugă factură
            </a>
        </div>
    </div>

    <form method="GET" class="bg-white p-4 rounded shadow mb-6 flex items-center gap-4">
        <select name="categorie_id" class="p-2 border rounded">
            <option value="">Toate categoriile</option>
            <?php while($c = $cats->fetch_assoc()): ?>
                <option value="<?= $c['id'] ?>"
                    <?= ($c['id'] == ($_GET['categorie_id'] ?? 0)) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['nume']) ?>
                </option>
            <?php endwhile; ?>
        </select>

        <input type="text" name="search" placeholder="Caută factură..."
               value="<?= htmlspecialchars($_GET['search'] ?? '') ?>"
               class="p-2 border rounded flex-1">

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Aplică
        </button>
    </form>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm text-center">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3">Denumire</th>
                    <th class="p-3">Categorie</th>
                    <th class="p-3">Data</th>
                    <th class="p-3">Fără TVA</th>
                    <th class="p-3">TVA</th>
                    <th class="p-3">Total cu TVA</th>
                    <th class="p-3">Acțiuni</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
            <?php while($f = $result->fetch_assoc()): ?>
                <?php [$baza, $valoareTva, $totalCuTva, $areTva] = facturaTotals($f); ?>
                <tr class="hover:bg-gray-50">
                    <td class="p-3"><?= htmlspecialchars($f['nume']) ?></td>
                    <td class="p-3"><?= htmlspecialchars($f['categorie'] ?: '-') ?></td>
                    <td class="p-3"><?= htmlspecialchars($f['data_factura']) ?></td>
                    <td class="p-3"><?= number_format($baza, 2) ?> lei</td>
                    <td class="p-3"><?= $areTva ? number_format($valoareTva, 2) . ' lei' : '-' ?></td>
                    <td class="p-3 font-semibold"><?= number_format($totalCuTva, 2) ?> lei</td>
                    <td class="p-3 space-x-3">
                        <a href="/flotatrans/modules/Facturi/download.php?id=<?= $f['id'] ?>"
                           class="text-blue-600 hover:underline">Descarcă</a>

                        <a href="/flotatrans/modules/Facturi/edit.php?id=<?= $f['id'] ?>"
                           class="text-indigo-600 hover:underline">Editează</a>

                        <a href="/flotatrans/modules/Facturi/delete.php?id=<?= $f['id'] ?>"
                           onclick="return confirm('Ștergi această factură?')"
                           class="text-red-600 hover:underline">Șterge</a>
                    </td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>
