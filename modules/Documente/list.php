<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$sql = "
    SELECT d.*,
           m.numar_inmatriculare AS masina_nr,
           r.numar_inmatriculare AS remorca_nr,
           CASE
                WHEN d.data_expirare IS NULL THEN 999999
                ELSE DATEDIFF(d.data_expirare, CURDATE())
           END AS sortare_expirare
    FROM documente d
    LEFT JOIN masini m ON d.masina_id = m.id
    LEFT JOIN remorci r ON d.remorca_id = r.id
    ORDER BY sortare_expirare ASC
";

$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Documente</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Documente</h1>

        <a href="/flotatrans/Documente/add"
           class="bg-green-600 text-white px-5 py-2 rounded-lg shadow hover:bg-green-700 transition">
            + Adauga document
        </a>
    </div>

    <div class="overflow-x-auto bg-white rounded-lg shadow">
        <table class="min-w-full text-sm text-gray-700">

            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3 w-28 text-left">Tip</th>
                    <th class="p-3 w-56 text-left">Vehicul</th>
                    <th class="p-3 w-40 text-left">Nr document</th>
                    <th class="p-3 w-40 text-left">Emitent</th>
                    <th class="p-3 w-28 text-right">Fara TVA</th>
                    <th class="p-3 w-24 text-right">TVA</th>
                    <th class="p-3 w-28 text-right">Cu TVA</th>
                    <th class="p-3 w-32 text-left">Expira la</th>
                    <th class="p-3 w-32 text-center">Actiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">

            <?php while ($d = $result->fetch_assoc()): ?>

                <?php
                $zile_ramase = ceil((strtotime($d['data_expirare']) - time()) / 86400);

                if     ($zile_ramase <= 1)  $rowColor = "bg-red-200";
                elseif ($zile_ramase <= 7)  $rowColor = "bg-red-100";
                elseif ($zile_ramase <= 30) $rowColor = "bg-yellow-100";
                else                         $rowColor = "";
                ?>

                <tr class="hover:bg-gray-50 <?php echo $rowColor; ?>">

                    <td class="p-3 font-semibold"><?php echo strtoupper($d['tip']); ?></td>

                    <td class="p-3">
                        <?php if ($d['masina_id']): ?>
                            Camion: <span class="font-bold"><?php echo $d['masina_nr']; ?></span>
                        <?php elseif ($d['remorca_id']): ?>
                            Remorca: <span class="font-bold"><?php echo $d['remorca_nr']; ?></span>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>

                    <td class="p-3"><?php echo $d['numar_document'] ?: "-"; ?></td>
                    <td class="p-3"><?php echo $d['emitent'] ?: "-"; ?></td>

                    <td class="p-3 text-right">
                        <?php echo $d['valoare'] ? number_format($d['valoare'], 2) . " lei" : "-"; ?>
                    </td>

                    <td class="p-3 text-right text-orange-600">
                        <?php if (!empty($d['are_tva'])): ?>
                            <?php echo number_format($d['tva_valoare'] ?? 0, 2); ?> lei
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>

                    <td class="p-3 text-right font-bold text-green-700">
                        <?php if (!empty($d['are_tva'])): ?>
                            <?php echo number_format($d['valoare_cu_tva'] ?? $d['valoare'], 2); ?> lei
                        <?php else: ?>
                            <span class="text-gray-400 text-xs">fara TVA</span>
                        <?php endif; ?>
                    </td>

                    <td class="p-3"><?php echo $d['data_expirare']; ?></td>

                    <td class="p-3 text-center">
                        <a href="/flotatrans/Files/index?type=documente&id=<?php echo $d['id']; ?>"
                           class="text-purple-600 font-bold hover:underline">Documente</a>

                        <a href="/flotatrans/Documente/edit?id=<?php echo $d['id']; ?>"
                           class="text-blue-600 hover:underline">Editeaza</a>

                        <span class="text-gray-400 px-1">|</span>

                        <a href="/flotatrans/Documente/delete?id=<?php echo $d['id']; ?>"
                           onclick="return confirm('Sigur doresti sa stergi acest document?');"
                           class="text-red-600 hover:underline">Sterge</a>
                    </td>

                </tr>

            <?php endwhile; ?>

            </tbody>
        </table>
    </div>

</div>

</body>
</html>
