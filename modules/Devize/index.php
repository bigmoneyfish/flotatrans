<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

// Preluăm toate devizele
$sql = "
    SELECT d.*, 
           m.numar_inmatriculare AS camion_nr,
           r.numar_inmatriculare AS remorca_nr,
           u.name AS user_name
    FROM devize d
    LEFT JOIN masini m ON d.masina_id = m.id
    LEFT JOIN remorci r ON d.remorca_id = r.id
    LEFT JOIN users u ON d.introdus_de = u.id
    ORDER BY d.id DESC
";

$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Devize</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">
    
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Devize Service</h1>

        <a href="/flotatrans/Devize/add" 
           class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700">
            + Creează deviz
        </a>
    </div>

    <div class="overflow-x-auto bg-white shadow rounded-lg">
        <table class="min-w-full text-sm">

            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3 w-20">Număr</th>
                    <th class="p-3 w-28">Data</th>
                    <th class="p-3 w-40">Vehicul</th>
                    <th class="p-3">Client</th>
                    <th class="p-3 w-28 text-right">Total</th>
                    <th class="p-3 w-32">Introdus de</th>
                    <th class="p-3 w-28 text-center">Acțiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
            <?php while ($d = $result->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50">

                    <td class="p-3 font-semibold">#<?= $d['numar_deviz'] ?></td>

                    <td class="p-3"><?= $d['data'] ?></td>

                    <td class="p-3">
                        <?php if ($d['masina_id']): ?>
                            Camion: <b><?= $d['camion_nr'] ?></b>
                        <?php else: ?>
                            Remorcă: <b><?= $d['remorca_nr'] ?></b>
                        <?php endif; ?>
                    </td>

                    <td class="p-3"><?= htmlspecialchars($d['client']) ?></td>

                    <td class="p-3 text-right">
                        <?= number_format($d['total_general'], 2) ?> lei
                    </td>

                    <td class="p-3"><?= $d['user_name'] ?></td>

                    <td class="p-3 text-center whitespace-nowrap">

                        <a href="/flotatrans/Devize/view?id=<?= $d['id'] ?>" 
                           class="text-blue-600 hover:underline mr-3">
                           🔍 Vizualizează
                        </a>

                        <a href="/flotatrans/modules/Devize/generate_pdf.php?id=<?= $d['id'] ?>" 
                           class="text-red-600 hover:underline mr-3">
                           📄 PDF
                        </a>

                        <a href="/flotatrans/Devize/edit?id=<?= $d['id'] ?>" 
                           class="text-purple-600 hover:underline mr-3">
                           ✏ Editează
                        </a>

                        <a href="/flotatrans/Devize/delete?id=<?= $d['id'] ?>"
                           onclick="return confirm('Ștergi acest deviz?')"
                           class="text-red-700 hover:underline">
                           🗑 Șterge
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
