<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$sql = "
    SELECT d.*, 
           m.numar_inmatriculare AS masina_nr,
           r.numar_inmatriculare AS remorca_nr,
           DATEDIFF(d.data_expirare, CURDATE()) AS zile
    FROM documente d
    LEFT JOIN masini m ON d.masina_id = m.id
    LEFT JOIN remorci r ON d.remorca_id = r.id
    WHERE d.data_expirare IS NOT NULL
      AND DATEDIFF(d.data_expirare, CURDATE()) <= 30
    ORDER BY d.data_expirare ASC
";

$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Documente care expiră</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <h1 class="text-3xl font-bold mb-6">Documente care expiră în maxim 30 de zile</h1>

    <table class="w-full bg-white shadow rounded-lg">
        <thead class="bg-gray-200">
            <tr>
                <th class="p-3">Tip</th>
                <th>Vehicul</th>
                <th>Expiră la</th>
                <th>Zile rămase</th>
            </tr>
        </thead>

        <tbody>
        <?php while ($d = $result->fetch_assoc()): ?>

            <?php
            if     ($d['zile'] <= 1)  $color = "bg-red-300";
            elseif ($d['zile'] <= 7)  $color = "bg-red-100";
            elseif ($d['zile'] <= 30) $color = "bg-yellow-100";
            else                       $color = "";
            ?>

            <tr class="border-t <?= $color ?>">
                <td class="p-3 font-semibold"><?= strtoupper($d['tip']) ?></td>

                <td>
                    <?php if ($d['masina_id']): ?>
                        Camion: <b><?= $d['masina_nr'] ?></b>
                    <?php elseif ($d['remorca_id']): ?>
                        Remorcă: <b><?= $d['remorca_nr'] ?></b>
                    <?php endif; ?>
                </td>

                <td><?= $d['data_expirare'] ?></td>
                <td><?= $d['zile'] ?></td>

            </tr>

        <?php endwhile; ?>
        </tbody>
    </table>

</div>
</body>
</html>
