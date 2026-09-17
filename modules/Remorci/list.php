<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$sql = "
    SELECT 
        id,
        numar_inmatriculare,
        marca,
        model,
        tip,
        tip_proprietate,
        data_contract_expira,
        km_curenti
    FROM remorci
    ORDER BY numar_inmatriculare ASC
";

$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Remorci</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Remorci</h1>

        <?php if ($_SESSION['user']['role'] === 'admin'): ?>
        <a href="/flotatrans/modules/Remorci/add.php"
           class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
           + Adaugă remorcă
        </a>
        <?php endif; ?>
    </div>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm text-center">

            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3">Număr</th>
                    <th class="p-3">Marca</th>
                    <th class="p-3">Model</th>
                    <th class="p-3">Tip remorcă</th>
                    <th class="p-3">Tip proprietate</th>
                    <th class="p-3">Leasing până la</th>
                    <th class="p-3">Km</th>

                    <?php if ($_SESSION['user']['role'] === 'admin'): ?>
                    <th class="p-3">Acțiuni</th>
                    <?php endif; ?>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">

            <?php while ($r = $result->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50">

                    <td class="p-3"><?= htmlspecialchars($r['numar_inmatriculare']) ?></td>
                    <td class="p-3"><?= htmlspecialchars($r['marca']) ?></td>
                    <td class="p-3"><?= htmlspecialchars($r['model']) ?></td>
                    <td class="p-3"><?= htmlspecialchars($r['tip']) ?></td>
                    <td class="p-3"><?= htmlspecialchars($r['tip_proprietate']) ?></td>

                    <td class="p-3">
                        <?= $r['tip_proprietate'] === "leasing" ? htmlspecialchars($r['data_contract_expira']) : "-" ?>
                    </td>

                    <td class="p-3"><?= $r['km_curenti'] ?></td>

                    
                    <td class="px-2 py-1 whitespace-nowrap">
<a href="/flotatrans/modules/Remorci/Statistici/index.php?remorca_id=<?= $r['id'] ?>"
   class="text-purple-600 hover:underline text-xs">
   Statistici
</a>
<?php if ($_SESSION['user']['role'] === 'admin'): ?>
    <a href="/flotatrans/modules/Remorci/edit.php?id=<?= $r['id'] ?>"
       class="text-blue-600 hover:underline text-xs">
       Editează
    </a>

    

    
</td>

                    <?php endif; ?>

                </tr>
            <?php endwhile; ?>

            </tbody>

        </table>
    </div>

</div>

</body>
</html>
