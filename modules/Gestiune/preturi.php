<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$id = $_GET['id'] ?? 0;

// Preluăm obiectul
$stmt = $conn->prepare("SELECT * FROM obiecte_gestiune WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$obiect = $stmt->get_result()->fetch_assoc();

if (!$obiect) {
    die("Obiectul nu există.");
}

// Preluăm istoricul prețurilor
$sql = "
    SELECT pret, data_start 
    FROM obiecte_gestiune_preturi
    WHERE obiect_id = $id
    ORDER BY data_start ASC
";
$preturi = $conn->query($sql);

// Pregătim date pentru grafic
$labels = [];
$values = [];

while ($p = $preturi->fetch_assoc()) {
    $labels[] = date("d.m.Y", strtotime($p['data_start']));
    $values[] = floatval($p['pret']);
}

// Reset pointer pentru tabel (refolosim $preturi)
$preturi = $conn->query($sql);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Evoluție preț – <?= htmlspecialchars($obiect['nume']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-4xl">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Evoluție preț – <?= htmlspecialchars($obiect['nume']) ?></h1>

        <a href="/flotatrans/Gestiune/index"
           class="bg-gray-600 text-white px-3 py-2 rounded hover:bg-gray-700">
            Înapoi
        </a>
    </div>

    <!-- CARD INFO -->
    <div class="bg-white p-6 rounded shadow mb-6">
        <p><b>Preț curent:</b> <?= number_format($obiect['pret_curent'], 2) ?> lei</p>
        <p><b>Unitate măsură:</b> <?= $obiect['unitate'] ?></p>
    </div>

    <!-- GRAFIC -->
    <div class="bg-white p-6 rounded shadow mb-6">
        <h2 class="text-xl font-bold mb-4">Grafic evoluție preț</h2>

        <canvas id="priceChart" height="100"></canvas>

        <script>
            const ctx = document.getElementById('priceChart').getContext('2d');

            const chart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: <?= json_encode($labels) ?>,
                    datasets: [{
                        label: "Preț (lei)",
                        data: <?= json_encode($values) ?>,
                        borderColor: "rgba(75, 192, 192, 1)",
                        backgroundColor: "rgba(75, 192, 192, 0.2)",
                        tension: 0.3,
                        borderWidth: 2,
                        pointRadius: 3,
                        pointBackgroundColor: "rgba(75,192,192,1)"
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: { display: true }
                    },
                    scales: {
                        y: {
                            beginAtZero: false
                        }
                    }
                }
            });
        </script>
    </div>

    <!-- ISTORIC PREȚURI -->
    <div class="bg-white p-6 rounded shadow mb-10">
        <h2 class="text-xl font-bold mb-4">Istoric prețuri</h2>

        <table class="w-full table-auto text-sm">
            <thead class="bg-gray-200 text-gray-700 text-xs uppercase">
                <tr>
                    <th class="p-3">Data</th>
                    <th class="p-3 text-right">Preț (lei)</th>
                </tr>
            </thead>
            <tbody>

            <?php while ($p = $preturi->fetch_assoc()): ?>
                <tr class="border-b hover:bg-gray-50">
                    <td class="p-3"><?= date("d.m.Y", strtotime($p['data_start'])) ?></td>
                    <td class="p-3 text-right"><?= number_format($p['pret'], 2) ?></td>
                </tr>
            <?php endwhile; ?>

            </tbody>
        </table>

    </div>

</div>

</body>
</html>
