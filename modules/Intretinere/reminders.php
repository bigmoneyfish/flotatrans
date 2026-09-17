<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$sql = "
    SELECT 
        ia.*,
        m.numar_inmatriculare,
        m.km_curenti,
        DATEDIFF(ia.data_urmatoare_revizie, CURDATE()) AS zile_ramase
    FROM intretinere_auto ia
    JOIN masini m ON ia.masina_id = m.id
    ORDER BY ia.data_urmatoare_revizie ASC
";

$res = $conn->query($sql);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Remindere Întreținere Auto</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <h1 class="text-3xl font-bold mb-6">Remindere Întreținere Auto</h1>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3 text-left">Mașină</th>
                    <th class="p-3 text-left">Km actuali</th>
                    <th class="p-3 text-left">Km următoare revizie</th>
                    <th class="p-3 text-left">Data următoare revizie</th>
                    <th class="p-3 text-left">Zile rămase</th>
                    <th class="p-3 text-left">Observații</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
            <?php while ($row = $res->fetch_assoc()): ?>
                
                <?php
                $z = $row['zile_ramase'];

                if ($z < 0)              $color = "bg-red-300";
                elseif ($z <= 1)         $color = "bg-red-200";
                elseif ($z <= 15)        $color = "bg-red-100";
                elseif ($z <= 30)        $color = "bg-yellow-100";
                else                     $color = "";
                ?>

                <tr class="hover:bg-gray-50 <?= $color ?>">

                    <td class="p-3 font-semibold"><?= $row['numar_inmatriculare'] ?></td>

                    <td class="p-3"><?= number_format($row['km_curenti']) ?> km</td>

                    <td class="p-3"><?= number_format($row['km_urmator_revizie']) ?> km</td>

                    <td class="p-3"><?= $row['data_urmatoare_revizie'] ?></td>

                    <td class="p-3 font-bold"><?= $z ?> zile</td>

                    <td class="p-3"><?= nl2br(htmlspecialchars($row['observatii'])) ?></td>

                </tr>

            <?php endwhile; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>
