<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();
require_once __DIR__ . "/_angajati_status.php";
// DOCUMENTE care expiră în următoarele 90 zile
$sql_docs = "
    SELECT d.*, 
           m.numar_inmatriculare AS masina_nr,
           r.numar_inmatriculare AS remorca_nr,
           DATEDIFF(d.data_expirare, CURDATE()) AS zile
    FROM documente d
    LEFT JOIN masini m ON d.masina_id = m.id
    LEFT JOIN remorci r ON d.remorca_id = r.id
    WHERE DATEDIFF(d.data_expirare, CURDATE()) <= 90
      AND DATEDIFF(d.data_expirare, CURDATE()) >= 0
    ORDER BY d.data_expirare ASC
";
$docs_exp = $conn->query($sql_docs);

// CARDURI (<= 28 zile) – șoferii dezactivați apar la final și sunt marcați (dezactivat)
$carduriRes = $conn->query("
    SELECT c.*,
           DATEDIFF(c.urmatoare_desc, CURDATE()) AS zile
    FROM carduri_tahograf c
    WHERE DATEDIFF(c.urmatoare_desc, CURDATE()) <= 28
    ORDER BY c.urmatoare_desc ASC, c.nume_sofer ASC
");
$angajatiIndex = tahograf_build_angajati_index($conn);
$carduri = [];
while ($carduriRes && ($row = $carduriRes->fetch_assoc())) {
    $status = tahograf_get_angajat_status_for_card((string)$row['nume_sofer'], $angajatiIndex);
    $row['activ_angajat'] = $status['matched'] ? (int)$status['activ'] : 1;
    $carduri[] = $row;
}
tahograf_sort_cards_with_inactive_last($carduri);

// TAHOGRAFE CAMION (<= 90 zile)
$sql_tah = "
    SELECT t.*, m.numar_inmatriculare AS camion_nr,
           DATEDIFF(t.urmatoare_desc, CURDATE()) AS zile
    FROM tahograf_camion t
    LEFT JOIN masini m ON t.camion_id = m.id
    WHERE DATEDIFF(t.urmatoare_desc, CURDATE()) <= 90
    ORDER BY t.urmatoare_desc ASC
";
$tahografe = $conn->query($sql_tah);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Remindere Tahograf</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 space-y-10">

    <div>
        <h1 class="text-3xl font-bold mb-4">Remindere Carduri Tahograf</h1>
        <div class="bg-white shadow rounded-lg overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-200 uppercase text-xs text-gray-700">
                    <tr>
                        <th class="p-3 text-left">Șofer</th>
                        <th class="p-3 text-left">Ultima desc.</th>
                        <th class="p-3 text-left">Următoarea desc.</th>
                        <th class="p-3 text-left">Zile rămase</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                <?php foreach ($carduri as $c): ?>
                    <?php
                    $zile = (int)$c['zile'];
                    $dezactivat = ((int)$c['activ_angajat'] === 0);

                    if ($dezactivat) {
                        // Fără alertă pentru șoferii dezactivați – doar îi marcăm și îi mutăm la final prin ORDER BY.
                        $color = "bg-gray-100 text-gray-500";
                    } else {
                        if ($zile <= 1)        $color = "bg-red-300";
                        elseif ($zile <= 7)    $color = "bg-red-100";
                        elseif ($zile <= 15)   $color = "bg-yellow-100";
                        elseif ($zile <= 28)   $color = "bg-yellow-50";
                        else                   $color = "";
                    }
                    $soferLabel = $c['nume_sofer'] . ($dezactivat ? " (dezactivat)" : "");
                    ?>
                    <tr class="hover:bg-gray-50 <?= $color ?>">
                        <td class="p-3 font-semibold"><?= htmlspecialchars($soferLabel) ?></td>
                        <td class="p-3"><?= $c['data_ultima_desc'] ?></td>
                        <td class="p-3"><?= $c['urmatoare_desc'] ?></td>
                        <td class="p-3"><?= $zile ?> zile</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div>
        <h1 class="text-3xl font-bold mb-4">Remindere Tahografe Camioane</h1>
        <div class="bg-white shadow rounded-lg overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-200 uppercase text-xs text-gray-700">
                    <tr>
                        <th class="p-3 text-left">Camion</th>
                        <th class="p-3 text-left">Ultima desc.</th>
                        <th class="p-3 text-left">Următoarea desc.</th>
                        <th class="p-3 text-left">Zile rămase</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                <?php while ($t = $tahografe->fetch_assoc()): ?>
                    <?php
                    $zile = $t['zile'];
                    if ($zile <= 1)         $color = "bg-red-300";
                    elseif ($zile <= 7)     $color = "bg-red-100";
                    elseif ($zile <= 30)    $color = "bg-yellow-100";
                    elseif ($zile <= 90)    $color = "bg-yellow-50";
                    else                    $color = "";
                    ?>
                    <tr class="hover:bg-gray-50 <?= $color ?>">
                        <td class="p-3 font-semibold"><?= $t['camion_nr'] ?></td>
                        <td class="p-3"><?= $t['data_ultima_desc'] ?></td>
                        <td class="p-3"><?= $t['urmatoare_desc'] ?></td>
                        <td class="p-3"><?= $zile ?> zile</td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

<div class="mt-12">
    <h1 class="text-3xl font-bold mb-4">Remindere Documente Expirare</h1>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 uppercase text-xs text-gray-700">
                <tr>
                    <th class="p-3 text-left">Vehicul</th>
                    <th class="p-3 text-left">Tip document</th>
                    <th class="p-3 text-left">Număr</th>
                    <th class="p-3 text-left">Expiră la</th>
                    <th class="p-3 text-left">Zile rămase</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
            <?php while ($d = $docs_exp->fetch_assoc()): ?>
                <?php
                $zile = $d['zile'];

                if ($zile <= 1)         $color = "bg-red-300";
                elseif ($zile <= 7)     $color = "bg-red-100";
                elseif ($zile <= 30)    $color = "bg-yellow-100";
                elseif ($zile <= 90)    $color = "bg-yellow-50";
                else                    $color = "";
                ?>

                <tr class="hover:bg-gray-50 <?= $color ?>">

                    <td class="p-3 font-semibold">
                        <?php if ($d['masina_id']): ?>
                            Camion: <?= $d['masina_nr'] ?>
                        <?php else: ?>
                            Remorcă: <?= $d['remorca_nr'] ?>
                        <?php endif; ?>
                    </td>

                    <td class="p-3"><?= strtoupper($d['tip']) ?></td>
                    <td class="p-3"><?= htmlspecialchars($d['numar_document']) ?></td>
                    <td class="p-3"><?= $d['data_expirare'] ?></td>
                    <td class="p-3"><?= $zile ?> zile</td>

                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

</div>
</body>
</html>
