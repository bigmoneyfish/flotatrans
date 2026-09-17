<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$rez = $conn->query("
    SELECT ca.*, u.email AS introdus_de_nume
    FROM cheltuieli_admin ca
    LEFT JOIN users u ON u.id = ca.introdus_de
    ORDER BY ca.data_cheltuiala DESC
");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Cheltuieli Administrative</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Cheltuieli Administrative</h1>

        <a href="add" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700">
            + Adauga Cheltuiala
        </a>
    </div>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 uppercase text-xs text-gray-700">
                <tr>
                    <th class="p-3 text-left">Data</th>
                    <th class="p-3 text-left">Categorie</th>
                    <th class="p-3 text-left">Descriere</th>
                    <th class="p-3 text-right">Fara TVA</th>
                    <th class="p-3 text-right">TVA</th>
                    <th class="p-3 text-right">Cu TVA</th>
                    <th class="p-3 text-left">Recurenta</th>
                    <th class="p-3 text-left">Fisier</th>
                    <th class="p-3 text-center">Actiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
                <?php while ($c = $rez->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50">

                    <td class="p-3"><?php echo $c['data_cheltuiala']; ?></td>
                    <td class="p-3 font-bold"><?php echo htmlspecialchars($c['categorie']); ?></td>
                    <td class="p-3"><?php echo nl2br(htmlspecialchars($c['descriere'])); ?></td>

                    <td class="p-3 text-right font-bold text-red-700">
                        <?php echo number_format($c['valoare'], 2); ?> lei
                    </td>

                    <td class="p-3 text-right text-orange-600">
                        <?php if (!empty($c['are_tva'])): ?>
                            <?php echo number_format($c['tva_valoare'] ?? 0, 2); ?> lei
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>

                    <td class="p-3 text-right font-bold text-green-700">
                        <?php if (!empty($c['are_tva'])): ?>
                            <?php echo number_format($c['valoare_cu_tva'] ?? $c['valoare'], 2); ?> lei
                        <?php else: ?>
                            <span class="text-gray-400 text-xs">fara TVA</span>
                        <?php endif; ?>
                    </td>

                    <td class="p-3"><?php echo $c['recurenta'] === 'lunar' ? 'Lunar' : '-'; ?></td>

                    <td class="p-3">
                        <a href="/flotatrans/Files/index?type=cheltuieli_admin&id=<?php echo $c['id']; ?>"
                           class="text-purple-600 font-bold hover:underline">
                            Documente
                        </a>

                        <?php if ($c['atasament']): ?>
                            <a class="text-blue-600 underline"
                               href="/flotatrans/uploads/admin_cheltuieli/<?php echo $c['atasament']; ?>"
                               target="_blank">Descarca</a>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>

                    <td class="p-3 text-center">
                        <a href="edit?id=<?php echo $c['id']; ?>" class="text-blue-600 hover:underline">Editeaza</a> |
                        <a href="delete?id=<?php echo $c['id']; ?>"
                           class="text-red-600 hover:underline"
                           onclick="return confirm('Sigur doresti sa stergi aceasta cheltuiala?');">
                           Sterge
                        </a>
                    </td>

                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>
