<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

// Mecanic are acces doar la Intretinere Auto si Intretinere Remorci
$role = $_SESSION['user']['role'];

$remorci_km_col = null;
$col = $conn->query("SHOW COLUMNS FROM remorci LIKE 'km_curenti'");
if ($col && $col->num_rows > 0) {
    $remorci_km_col = 'km_curenti';
} else {
    $col = $conn->query("SHOW COLUMNS FROM remorci LIKE 'km_actuali'");
    if ($col && $col->num_rows > 0) {
        $remorci_km_col = 'km_actuali';
    }
}
$remorci_km_select = $remorci_km_col ? "r.`$remorci_km_col`" : "0";

$sql = "
    SELECT ir.*, 
           r.numar_inmatriculare,
           $remorci_km_select AS km_curenti_bd,
           DATEDIFF(ir.data_urmatoare_revizie, CURDATE()) AS zile
    FROM intretinere_remorci ir
    JOIN remorci r ON ir.remorca_id = r.id
    ORDER BY ir.data_urmatoare_revizie ASC
";
$res = $conn->query($sql);

function progres_km($km_lucrare, $km_curenti, $km_urmator) {
    $interval = $km_urmator - $km_lucrare;
    if ($interval <= 0) {
        return ($km_curenti >= $km_urmator && $km_urmator > 0) ? 100 : 0;
    }

    $parcurs = $km_curenti - $km_lucrare;
    return min(100, max(0, round(($parcurs / $interval) * 100)));
}

$categorii_label = [
    'ulei'         => 'Ulei motor',
    'ulei_cutie'   => 'Ulei cutie',
    'discuri'      => 'Discuri frână',
    'placute'      => 'Plăcuțe frână',
    'anvelope'     => 'Anvelope',
];
?>
<!DOCTYPE html>
<html>
<head>
    <title>Întreținere Remorci</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Întreținere Remorci</h1>

        <a href="/flotatrans/IntretinereRemorci/add" 
           class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700">
            + Adaugă întreținere
        </a>
    </div>

    <?php if (isset($_GET['added'])): ?>
        <div class="bg-green-100 text-green-800 p-3 rounded mb-4">✔ Înregistrare adăugată cu succes.</div>
    <?php endif; ?>
    <?php if (isset($_GET['updated'])): ?>
        <div class="bg-blue-100 text-blue-800 p-3 rounded mb-4">✔ Înregistrare actualizată.</div>
    <?php endif; ?>
    <?php if (isset($_GET['deleted'])): ?>
        <div class="bg-red-100 text-red-800 p-3 rounded mb-4">✔ Înregistrare ștearsă.</div>
    <?php endif; ?>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3 text-left">Remorcă</th>
                    <th class="p-3 text-left">Categorie</th>
                    <th class="p-3 text-left">Km actuali</th>
                    <th class="p-3 text-left">Km lucrare</th>
                    <th class="p-3 text-left">Revizie la (km)</th>
                    <th class="p-3 text-left">Km rămași</th>
                    <th class="p-3 text-left">Progres</th>
                    <th class="p-3 text-left">Ultima revizie</th>
                    <th class="p-3 text-left">Următoarea revizie</th>
                    <th class="p-3 text-left">Zile rămase</th>
                    <th class="p-3 text-left">Observații</th>
                    <th class="p-3 text-center w-40">Acțiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
            <?php while ($row = $res->fetch_assoc()): ?>

                <?php
                $z = $row['zile'];
                $km_curenti_bd = (int)($row['km_curenti_bd'] ?? 0);
                $km_lucrare = (int)($row['km_actuali'] ?? 0);
                $km_urmator = (int)($row['km_urmator_revizie'] ?? 0);
                $km_ramasi = $km_urmator - $km_curenti_bd;
                $progres = progres_km($km_lucrare, $km_curenti_bd, $km_urmator);

                if ($z < 0)             $color = "bg-red-300";
                elseif ($z <= 1)        $color = "bg-red-200";
                elseif ($z <= 15)       $color = "bg-red-100";
                elseif ($z <= 30)       $color = "bg-yellow-100";
                else                    $color = "";

                if ($km_ramasi <= 500)      $km_color = "text-red-600 font-bold";
                elseif ($km_ramasi <= 1500) $km_color = "text-orange-600 font-bold";
                elseif ($km_ramasi <= 3000) $km_color = "text-yellow-600 font-bold";
                else                        $km_color = "text-green-700";

                $cat_label = $categorii_label[$row['categorie']] ?? ucfirst($row['categorie']);
                ?>

                <tr class="hover:bg-gray-50 <?= $color ?>">

                    <td class="p-3 font-semibold"><?= htmlspecialchars($row['numar_inmatriculare']) ?></td>

                    <td class="p-3">
                        <span class="px-2 py-1 bg-blue-100 text-blue-800 rounded text-xs font-medium">
                            <?= htmlspecialchars($cat_label) ?>
                        </span>
                    </td>

                    <td class="p-3"><?= number_format($km_curenti_bd) ?> km</td>

                    <td class="p-3"><?= number_format($km_lucrare) ?> km</td>

                    <td class="p-3"><?= number_format($km_urmator) ?> km</td>

                    <td class="p-3 <?= $km_color ?>">
                        <?= number_format($km_ramasi) ?> km
                    </td>

                    <td class="p-3">
                        <div class="w-full bg-gray-200 rounded relative h-5 overflow-hidden">
                            <div class="bg-blue-600 h-5 rounded"
                                 style="width: <?= $progres ?>%"></div>
                            <span class="absolute inset-0 text-xs text-center leading-5 <?= $progres > 50 ? 'text-white' : 'text-gray-800' ?>">
                                <?= $progres ?>%
                            </span>
                        </div>
                    </td>

                    <td class="p-3"><?= $row['data_ultima_revizie'] ?></td>

                    <td class="p-3"><?= $row['data_urmatoare_revizie'] ?></td>

                    <td class="p-3 font-semibold"><?= $z ?> zile</td>

                    <td class="p-3"><?= nl2br(htmlspecialchars($row['observatii'])) ?></td>

                    <td class="p-3 text-center space-x-2">

                        <a href="/flotatrans/IntretinereRemorci/edit?id=<?= $row['id'] ?>"
                           class="text-blue-600 hover:underline">
                           Editează
                        </a>

                        <?php if ($role === 'admin'): ?>
                        <a href="/flotatrans/IntretinereRemorci/delete?id=<?= $row['id'] ?>"
                           onclick="return confirm('Ștergi această înregistrare?');"
                           class="text-red-600 hover:underline">
                           Șterge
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
