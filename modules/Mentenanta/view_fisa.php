<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("
    SELECT f.*, 
           m.numar_inmatriculare AS camion_nr,
           r.numar_inmatriculare AS remorca_nr,
           u.name AS user_name
    FROM mentenanta f
    LEFT JOIN masini m ON f.masina_id = m.id
    LEFT JOIN remorci r ON f.remorca_id = r.id
    LEFT JOIN users u ON f.introdus_de = u.id
    WHERE f.id = ?
    LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$fisa = $stmt->get_result()->fetch_assoc();

if (!$fisa) die("Fișa nu există.");

$isAdmin = ($_SESSION['user']['role'] === 'admin');

// Preluăm consumurile
$cons = $conn->query("
    SELECT m.*, o.nume 
    FROM obiecte_gestiune_miscari m
    LEFT JOIN obiecte_gestiune o ON o.id = m.obiect_id
    WHERE m.mentenanta_id = $id
    ORDER BY m.created_at DESC
");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Fișă Mentenanță</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-3xl">

    <div class="flex justify-between mb-6 items-center">
        <h1 class="text-3xl font-bold">Fișă Mentenanță #<?= $id ?></h1>

        <div class="space-x-2">
            <a href="/flotatrans/Files/index?type=mentenanta&id=<?= $id ?>"
               class="bg-purple-600 text-white px-3 py-2 rounded hover:bg-purple-700">
               Documente
            </a>

            <?php if ($isAdmin): ?>
            <a href="/flotatrans/Mentenanta/edit_fisa?id=<?= $id ?>"
               class="bg-blue-600 text-white px-3 py-2 rounded hover:bg-blue-700">
               Editează
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- CARD FIȘĂ -->
    <div class="bg-white p-6 rounded shadow mb-6">
        <p><b>Data:</b> <?= $fisa['data'] ?></p>

        <p><b>Vehicul:</b>
            <?php if ($fisa['masina_id']): ?>
                Camion: <b><?= $fisa['camion_nr'] ?></b>
            <?php else: ?>
                Remorcă: <b><?= $fisa['remorca_nr'] ?></b>
            <?php endif; ?>
        </p>

        <p><b>Descriere lucrare:</b><br><?= nl2br($fisa['descriere']) ?></p>

        <p><b>Cost piese:</b> <?= number_format($fisa['cost_piese'], 2) ?> lei</p>
        <p><b>Cost manoperă:</b> <?= number_format($fisa['cost_manopera'], 2) ?> lei</p>

        <p><b>Introdus de:</b> <?= $fisa['user_name'] ?></p>
        <p><b>Amortizare până la:</b> <?= $fisa['data_amortizare'] ?: "-" ?></p>
    </div>

    <!-- CONSUM PIESĂ -->
    <div class="flex justify-between items-center mb-3">
        <h2 class="text-xl font-bold">Consum piese / materiale</h2>

        <a href="/flotatrans/Mentenanta/consum_add?id=<?= $id ?>"
           class="bg-green-600 text-white px-3 py-2 rounded hover:bg-green-700">
            + Consumă obiect
        </a>
    </div>

    <div class="bg-white shadow rounded overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-200 text-gray-700 text-xs uppercase">
                <tr>
                    <th class="p-3">Obiect</th>
                    <th class="p-3 text-center">Cantitate</th>
                    <th class="p-3 text-center">Km</th>
                    <th class="p-3 text-center">Data</th>
                </tr>
            </thead>
            <tbody>

            <?php while ($c = $cons->fetch_assoc()): ?>
                <tr class="border-b hover:bg-gray-50">
                    <td class="p-3"><?= htmlspecialchars($c['nume']) ?></td>
                    <td class="p-3 text-center"><?= $c['cantitate'] ?></td>
                    <td class="p-3 text-center"><?= $c['km_masina'] ?></td>
                    <td class="p-3 text-center"><?= date("d.m.Y H:i", strtotime($c['created_at'])) ?></td>
                </tr>
            <?php endwhile; ?>

            </tbody>
        </table>
    </div>

</div>
</body>
</html>
