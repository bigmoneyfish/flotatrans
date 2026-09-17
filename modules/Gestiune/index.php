<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$isAdmin = ($_SESSION['user']['role'] === 'admin');

// FILTRE
$search = $_GET['search'] ?? '';
$stoc_filter = $_GET['stoc'] ?? '';
$pret_min = $_GET['pret_min'] ?? '';
$pret_max = $_GET['pret_max'] ?? '';
$sort = $_GET['sort'] ?? '';

$conditions = [];

// Filtru nume
if ($search !== '') {
    $s = $conn->real_escape_string($search);
    $conditions[] = "nume LIKE '%$s%'";
}

// Filtru stoc
if ($stoc_filter === "zero") {
    $conditions[] = "stoc_curent = 0";
} elseif ($stoc_filter === "pozitiv") {
    $conditions[] = "stoc_curent > 0";
}

// Preț minim
if ($pret_min !== '' && is_numeric($pret_min)) {
    $conditions[] = "pret_curent >= " . floatval($pret_min);
}

// Preț maxim
if ($pret_max !== '' && is_numeric($pret_max)) {
    $conditions[] = "pret_curent <= " . floatval($pret_max);
}

$whereSQL = "";
if (!empty($conditions)) {
    $whereSQL = "WHERE " . implode(" AND ", $conditions);
}

// SORTARE
$orderBy = "ORDER BY nume ASC"; // implicit

switch ($sort) {
    case "nume_asc":  $orderBy = "ORDER BY nume ASC"; break;
    case "nume_desc": $orderBy = "ORDER BY nume DESC"; break;

    case "pret_asc":  $orderBy = "ORDER BY pret_curent ASC"; break;
    case "pret_desc": $orderBy = "ORDER BY pret_curent DESC"; break;

    case "stoc_asc":  $orderBy = "ORDER BY stoc_curent ASC"; break;
    case "stoc_desc": $orderBy = "ORDER BY stoc_curent DESC"; break;
}

$sql = "
    SELECT *
    FROM obiecte_gestiune
    $whereSQL
    $orderBy
";

$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Gestiune – Obiecte</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-6xl">

    <div class="flex justify-between mb-6 items-center">
        <h1 class="text-3xl font-bold">Gestiune – Obiecte</h1>

        <?php if ($isAdmin): ?>
        <a href="/flotatrans/Gestiune/add"
           class="bg-green-600 text-white px-4 py-2 rounded shadow hover:bg-green-700">
            + Adaugă obiect
        </a>
        <?php endif; ?>
    </div>

    <!-- FILTRE -->
    <form method="GET" class="bg-white p-4 rounded shadow mb-6">
        <div class="grid grid-cols-1 md:grid-cols-5 gap-4">

            <!-- Nume obiect -->
            <div>
                <label class="text-xs text-gray-600 font-semibold">Nume obiect</label>
                <input type="text" name="search"
                       value="<?= htmlspecialchars($search) ?>"
                       class="w-full p-2 border rounded">
            </div>

            <!-- Stoc -->
            <div>
                <label class="text-xs text-gray-600 font-semibold">Stoc</label>
                <select name="stoc" class="w-full p-2 border rounded">
                    <option value="">Toate</option>
                    <option value="zero" <?= $stoc_filter==="zero" ? "selected" : "" ?>>Doar stoc 0</option>
                    <option value="pozitiv" <?= $stoc_filter==="pozitiv" ? "selected" : "" ?>>Doar stoc > 0</option>
                </select>
            </div>

            <!-- Preț minim -->
            <div>
                <label class="text-xs text-gray-600 font-semibold">Preț minim</label>
                <input type="number" step="0.01" name="pret_min"
                       value="<?= htmlspecialchars($pret_min) ?>"
                       class="w-full p-2 border rounded">
            </div>

            <!-- Preț maxim -->
            <div>
                <label class="text-xs text-gray-600 font-semibold">Preț maxim</label>
                <input type="number" step="0.01" name="pret_max"
                       value="<?= htmlspecialchars($pret_max) ?>"
                       class="w-full p-2 border rounded">
            </div>

            <!-- Sortare -->
            <div>
                <label class="text-xs text-gray-600 font-semibold">Sortare</label>
                <select name="sort" class="w-full p-2 border rounded">
                    <option value="">Implicit</option>

                    <option value="nume_asc"  <?= $sort==="nume_asc" ? "selected" : "" ?>>Nume A → Z</option>
                    <option value="nume_desc" <?= $sort==="nume_desc" ? "selected" : "" ?>>Nume Z → A</option>

                    <option value="pret_asc"  <?= $sort==="pret_asc" ? "selected" : "" ?>>Preț crescător</option>
                    <option value="pret_desc" <?= $sort==="pret_desc" ? "selected" : "" ?>>Preț descrescător</option>

                    <option value="stoc_asc"  <?= $sort==="stoc_asc" ? "selected" : "" ?>>Stoc crescător</option>
                    <option value="stoc_desc" <?= $sort==="stoc_desc" ? "selected" : "" ?>>Stoc descrescător</option>
                </select>
            </div>

        </div>

        <div class="flex justify-between mt-4">
            <button class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
                Aplică filtre
            </button>

            <a href="/flotatrans/Gestiune/index"
               class="px-4 py-2 bg-gray-300 text-gray-800 rounded hover:bg-gray-400">
                Reset
            </a>
        </div>
    </form>

    <!-- LISTĂ OBIECTE -->
    <div class="bg-white shadow rounded-lg overflow-hidden">

        <table class="w-full table-auto text-sm">
            <thead class="bg-gray-200 text-gray-700 text-xs uppercase">
                <tr>
                    <th class="p-3 text-left">Nume</th>
                    <th class="p-3 text-center">Preț curent</th>
                    <th class="p-3 text-center">Stoc</th>
                    <th class="p-3 text-center">Manoperă</th>
                    <th class="p-3 text-center">Timp exec.</th>
                    <th class="p-3 text-center">Acțiuni</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">

            <?php while ($o = $result->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50">

                    <td class="p-3 font-medium"><?= htmlspecialchars($o['nume']) ?></td>

                    <td class="p-3 text-center"><?= number_format($o['pret_curent'], 2) ?> lei</td>

                    <td class="p-3 text-center">
                        <?= (int)$o['stoc_curent'] ?> <?= $o['unitate'] ?>
                    </td>

                    <td class="p-3 text-center">
                        <?= $o['manopera'] > 0 ? number_format($o['manopera'],2)." lei" : "-" ?>
                    </td>

                    <td class="p-3 text-center">
                        <?= $o['timp_exec_min'] ? $o['timp_exec_min']." min" : "-" ?>
                    </td>

                    <td class="p-3 text-center space-x-2 whitespace-nowrap">

                        <a href="/flotatrans/Gestiune/stoc?id=<?= $o['id'] ?>"
                           class="text-blue-600 hover:underline font-semibold">
                            📦 Stoc
                        </a>

                        <a href="/flotatrans/Gestiune/preturi?id=<?= $o['id'] ?>"
                           class="text-purple-600 hover:underline font-semibold">
                            📈 Preț
                        </a>

                        <?php if ($isAdmin): ?>
                        <a href="/flotatrans/Gestiune/edit?id=<?= $o['id'] ?>"
                           class="text-green-700 hover:underline font-semibold">
                            ✏ Editare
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
