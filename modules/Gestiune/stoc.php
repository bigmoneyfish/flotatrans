<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$isAdmin = ($_SESSION['user']['role'] === 'admin');

$id = $_GET['id'] ?? 0;

// Preluăm obiectul
$stmt = $conn->prepare("SELECT * FROM obiecte_gestiune WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$obiect = $stmt->get_result()->fetch_assoc();

if (!$obiect) {
    die("Obiectul nu există.");
}

// Preluăm mișcările de stoc
$sql = "
    SELECT m.*, 
           u.name AS user_name,
           ms.numar_inmatriculare AS masina_nr
    FROM obiecte_gestiune_miscari m
    LEFT JOIN users u ON u.id = m.user_id
    LEFT JOIN masini ms ON ms.id = m.masina_id
    WHERE m.obiect_id = $id
    ORDER BY m.created_at DESC
";

$miscari = $conn->query($sql);

?>
<!DOCTYPE html>
<html>
<head>
    <title>Stoc – <?= htmlspecialchars($obiect['nume']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-4xl">

    <div class="flex justify-between mb-6">
        <h1 class="text-3xl font-bold">Stoc – <?= htmlspecialchars($obiect['nume']) ?></h1>

        <?php if ($isAdmin): ?>
        <a href="/flotatrans/Gestiune/stoc_add?id=<?= $id ?>"
           class="bg-green-600 text-white px-4 py-2 rounded shadow hover:bg-green-700">
            + Adaugă intrare stoc
        </a>
        <?php endif; ?>
    </div>

    <div class="bg-white shadow rounded-lg overflow-hidden">

        <table class="w-full table-auto text-sm">
            <thead class="bg-gray-200 text-gray-700 text-xs uppercase">
                <tr>
                    <th class="p-3 text-center">Tip</th>
                    <th class="p-3 text-center">Cantitate</th>
                    <th class="p-3">Mașină</th>
                    <th class="p-3 text-center">Km</th>
                    <th class="p-3">Operat de</th>
                    <th class="p-3 text-center">Data</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
                <?php while ($m = $miscari->fetch_assoc()): ?>

                    <tr class="hover:bg-gray-50">

                        <td class="p-3 text-center font-semibold 
                                   <?= $m['tip'] === 'intrare' ? 'text-green-700' : 'text-red-700' ?>">
                            <?= strtoupper($m['tip']) ?>
                        </td>

                        <td class="p-3 text-center"><?= $m['cantitate'] ?> <?= $obiect['unitate'] ?></td>

                        <td class="p-3">
                            <?= $m['masina_nr'] ? $m['masina_nr'] : '-' ?>
                        </td>

                        <td class="p-3 text-center">
                            <?= $m['km_masina'] ? $m['km_masina'] : '-' ?>
                        </td>

                        <td class="p-3">
                            <?= htmlspecialchars($m['user_name']) ?>
                        </td>

                        <td class="p-3 text-center">
                            <?= date("d.m.Y H:i", strtotime($m['created_at'])) ?>
                        </td>

                    </tr>

                <?php endwhile; ?>
            </tbody>

        </table>
    </div>

</div>

</body>
</html>
