<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$sql = "
    SELECT t.*, m.numar_inmatriculare AS camion_nr, u.name AS user_name
    FROM tahograf_camion t
    LEFT JOIN masini m ON t.camion_id = m.id
    LEFT JOIN users u ON t.introdus_de = u.id
    ORDER BY t.urmatoare_desc ASC
";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Tahografe Camioane</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between mb-6 items-center">
        <h1 class="text-3xl font-bold">Tahografe Camioane</h1>

        <a href="/flotatrans/Tahograf/add_tahograf"
           class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 shadow">
           + Adaugă tahograf camion
        </a>
    </div>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 uppercase text-xs text-gray-700">
                <tr>
                    <th class="p-3 text-left">Camion</th>
                    <th class="p-3 text-left">Ultima descărcare</th>
                    <th class="p-3 text-left">Următoarea descărcare</th>
                    <th class="p-3 text-left">Zile rămase</th>
                    <th class="p-3 text-left">Observații</th>
                    <th class="p-3 text-center">Acțiuni</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
            <?php while ($t = $result->fetch_assoc()): ?>
                <?php
                $zile = ceil((strtotime($t['urmatoare_desc']) - time()) / 86400);
                if ($zile <= 1)         { $color = "bg-red-300";    $status="Critic"; $icon="⚠️"; }
                elseif ($zile <= 7)     { $color = "bg-red-100";    $status="Urgent"; $icon="⏰"; }
                elseif ($zile <= 30)    { $color = "bg-yellow-100"; $status="Curând"; $icon="⌛"; }
                elseif ($zile <= 90)    { $color = "bg-yellow-50";  $status="În termen"; $icon="✅"; }
                else                    { $color = "";              $status="OK"; $icon="✅"; }
                ?>
                <tr class="hover:bg-gray-50 <?= $color ?>">
                    <td class="p-3 font-semibold"><?= htmlspecialchars($t['camion_nr']) ?></td>
                    <td class="p-3"><?= $t['data_ultima_desc'] ?></td>
                    <td class="p-3"><?= $t['urmatoare_desc'] ?></td>
                    <td class="p-3">
                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs bg-white/70">
                            <?= $icon ?> <?= $zile ?> zile (<?= $status ?>)
                        </span>
                    </td>
                    <td class="p-3"><?= nl2br(htmlspecialchars($t['observatii'])) ?></td>
                    <td class="p-3 text-center whitespace-nowrap">
                        <a href="/flotatrans/Tahograf/edit_tahograf?id=<?= $t['id'] ?>"
                           class="text-blue-600 hover:underline mr-2">Editează</a>
                        <a href="/flotatrans/Tahograf/delete_tahograf?id=<?= $t['id'] ?>"
                           onclick="return confirm('Ștergi acest tahograf?');"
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
