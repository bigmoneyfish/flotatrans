<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$isAdmin = ($_SESSION['user']['role'] === 'admin');

// FILTRE
$search = $_GET['search'] ?? '';
$categorie = $_GET['categorie'] ?? '';

$conditions = [];

if ($search !== '') {
    $s = $conn->real_escape_string($search);
    $conditions[] = "nume LIKE '%$s%'";
}

if ($categorie !== '') {
    $conditions[] = "categorie = '" . $conn->real_escape_string($categorie) . "'";
}

$whereSQL = "";
if (!empty($conditions)) {
    $whereSQL = "WHERE " . implode(" AND ", $conditions);
}

// LISTĂ ANGAJAȚI
$sql = "
    SELECT *
    FROM angajati
    $whereSQL
    ORDER BY nume ASC
";
$result = $conn->query($sql);

// STATISTICI
$stats = $conn->query("
    SELECT categorie, COUNT(*) AS total
    FROM angajati
    WHERE activ = 1
    GROUP BY categorie
");
$stat_data = [];
while ($s = $stats->fetch_assoc()) {
    $stat_data[$s['categorie']] = $s['total'];
}

function cat($c) { global $stat_data; return $stat_data[$c] ?? 0; }
?>
<!DOCTYPE html>
<html>
<head>
    <title>Angajați</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-6xl">

    <div class="flex justify-between mb-6 items-center">
        <h1 class="text-3xl font-bold">Angajați</h1>

        <?php if ($isAdmin): ?>
        <a href="/flotatrans/Angajati/add"
           class="bg-green-600 text-white px-4 py-2 rounded shadow hover:bg-green-700">
            + Adaugă angajat
        </a>
        <?php endif; ?>
    </div>

    <!-- STATISTICI -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white p-4 shadow rounded text-center">
            <p class="text-gray-500 text-sm">Șoferi</p>
            <p class="text-2xl font-bold"><?= cat('sofer') ?></p>
        </div>

        <div class="bg-white p-4 shadow rounded text-center">
            <p class="text-gray-500 text-sm">Garaj</p>
            <p class="text-2xl font-bold"><?= cat('garaj') ?></p>
        </div>

        <div class="bg-white p-4 shadow rounded text-center">
            <p class="text-gray-500 text-sm">Birou</p>
            <p class="text-2xl font-bold"><?= cat('birou') ?></p>
        </div>

        <div class="bg-white p-4 shadow rounded text-center">
            <p class="text-gray-500 text-sm">Alte categorii</p>
            <p class="text-2xl font-bold"><?= cat('alte') ?></p>
        </div>
    </div>

    <!-- FILTRE -->
    <form method="GET" class="bg-white p-4 rounded shadow mb-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">

            <div>
                <label class="text-xs text-gray-600 font-semibold">Caută angajat</label>
                <input type="text" name="search"
                       value="<?= htmlspecialchars($search) ?>"
                       class="w-full p-2 border rounded">
            </div>

            <div>
                <label class="text-xs text-gray-600 font-semibold">Categorie</label>
                <select name="categorie" class="w-full p-2 border rounded">
                    <option value="">Toate</option>
                    <option value="sofer"  <?= $categorie==='sofer' ? 'selected' : '' ?>>Șoferi</option>
                    <option value="garaj"  <?= $categorie==='garaj' ? 'selected' : '' ?>>Garaj</option>
                    <option value="birou"  <?= $categorie==='birou' ? 'selected' : '' ?>>Birou</option>
                    <option value="alte"   <?= $categorie==='alte' ? 'selected' : '' ?>>Alții</option>
                </select>
            </div>

        </div>

        <div class="flex justify-between mt-4">
            <button class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
                Aplică filtre
            </button>

            <a href="/flotatrans/Angajati/index"
               class="px-4 py-2 bg-gray-300 text-gray-800 rounded hover:bg-gray-400">
                Reset
            </a>
        </div>
    </form>

    <!-- TABEL ANGAJAȚI -->
    <div class="bg-white shadow rounded-lg overflow-hidden">

        <table class="w-full table-auto text-sm">
            <thead class="bg-gray-200 text-gray-700 text-xs uppercase">
                <tr>
                    <th class="p-3 text-left">Nume</th>
                    <th class="p-3 text-left">Funcție</th>
                    <th class="p-3 text-center">Categorie</th>
                    <th class="p-3 text-center">Data angajării</th>
                    <th class="p-3 text-center">Acțiuni</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">

            <?php while ($a = $result->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50">

                    <td class="p-3 font-medium"><?= htmlspecialchars($a['nume']) ?></td>

                    <td class="p-3"><?= htmlspecialchars($a['functie']) ?></td>

                    <td class="p-3 text-center capitalize"><?= $a['categorie'] ?></td>

                    <td class="p-3 text-center"><?= $a['data_angajarii'] ?></td>

                    <td class="p-3 text-center space-x-2 whitespace-nowrap">

                        <a href="/flotatrans/Angajati/view?id=<?= $a['id'] ?>"
                           class="text-blue-600 hover:underline font-semibold">
                            🔍 Vezi
                        </a>

                        <?php if ($isAdmin): ?>
                        <a href="/flotatrans/Angajati/edit?id=<?= $a['id'] ?>"
                           class="text-purple-600 hover:underline font-semibold">
                            ✏ Editare
                        </a>

                        <a onclick="return confirm('Sigur ștergi acest angajat?')"
                           href="/flotatrans/Angajati/delete?id=<?= $a['id'] ?>"
                           class="text-red-600 hover:underline font-semibold">
                            🗑 Șterge
                        </a>
                        <?php endif; ?>

                    </td>

                </tr>
            <?php endwhile; ?>

            </tbody>
        </table>

    </div>

</div>

</body>
</html>
