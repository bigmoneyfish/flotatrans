<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$sql = "
    SELECT f.*,
           m.numar_inmatriculare AS masina_nr,
           r.numar_inmatriculare AS remorca_nr,
           u.name AS user_name
    FROM mentenanta f
    LEFT JOIN masini m ON f.masina_id = m.id
    LEFT JOIN remorci r ON f.remorca_id = r.id
    LEFT JOIN users u ON f.introdus_de = u.id
    ORDER BY f.data DESC
";

$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Fise Mentenanta</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Fise Mentenanta</h1>

        <a href="/flotatrans/Mentenanta/add_fisa"
           class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700">
            + Adauga fisa
        </a>
    </div>

    <div class="overflow-x-auto bg-white shadow rounded-lg">
        <table class="min-w-full text-sm">

            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3 w-32">Data</th>
                    <th class="p-3 w-40">Vehicul</th>
                    <th class="p-3">Descriere</th>
                    <th class="p-3 w-24 text-right">Piese</th>
                    <th class="p-3 w-24 text-right">Manopera</th>
                    <th class="p-3 w-24 text-right">Fara TVA</th>
                    <th class="p-3 w-20 text-right">TVA</th>
                    <th class="p-3 w-28 text-right">Cu TVA</th>
                    <th class="p-3 w-32">Introdus de</th>
                    <th class="p-3 w-32">Amortizare pana la</th>
                    <th class="p-3 w-28 text-center">Actiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
            <?php while ($f = $result->fetch_assoc()):
                $total_baza = (float)$f['cost_piese'] + (float)$f['cost_manopera'];
            ?>
                <tr class="hover:bg-gray-50">

                    <td class="p-3"><?php echo $f['data']; ?></td>

                    <td class="p-3">
                        <?php if ($f['masina_id']): ?>
                            Camion: <b><?php echo $f['masina_nr']; ?></b>
                        <?php else: ?>
                            Remorca: <b><?php echo $f['remorca_nr']; ?></b>
                        <?php endif; ?>
                    </td>

                    <td class="p-3"><?php echo nl2br($f['descriere']); ?></td>

                    <td class="p-3 text-right"><?php echo number_format($f['cost_piese'], 2); ?> lei</td>
                    <td class="p-3 text-right"><?php echo number_format($f['cost_manopera'], 2); ?> lei</td>

                    <td class="p-3 text-right font-bold">
                        <?php echo number_format($total_baza, 2); ?> lei
                    </td>

                    <td class="p-3 text-right text-orange-600">
                        <?php if (!empty($f['are_tva'])): ?>
                            <?php echo number_format($f['tva_valoare'] ?? 0, 2); ?> lei
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>

                    <td class="p-3 text-right font-bold text-green-700">
                        <?php if (!empty($f['are_tva'])): ?>
                            <?php echo number_format($f['total_cu_tva'] ?? $total_baza, 2); ?> lei
                        <?php else: ?>
                            <span class="text-gray-400 text-xs">fara TVA</span>
                        <?php endif; ?>
                    </td>

                    <td class="p-3"><?php echo $f['user_name']; ?></td>
                    <td class="p-3"><?php echo $f['data_amortizare'] ?: "-"; ?></td>
                    <td class="p-3 text-center">
                        <a href="/flotatrans/Files/index?type=mentenanta&id=<?php echo $f['id']; ?>"
                           class="text-purple-600 font-bold hover:underline">Documente</a>

                        <a href="/flotatrans/Mentenanta/view_fisa?id=<?php echo $f['id']; ?>"
                           class="text-blue-600 hover:underline">Vezi</a>

                        <span class="text-gray-500">|</span>

                        <a onclick="return confirm('Stergi aceasta fisa?')"
                           href="/flotatrans/Mentenanta/delete_fisa?id=<?php echo $f['id']; ?>"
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
