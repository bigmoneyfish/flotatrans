<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("
    SELECT c.*, m.numar_inmatriculare
    FROM asigurare_cmr c
    LEFT JOIN masini m ON m.id = c.masina_id
    WHERE c.id = ?
    LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$cmr = $stmt->get_result()->fetch_assoc();

if (!$cmr) {
    die("Polița CMR nu există.");
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Detalii CMR</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

    <h1 class="text-2xl font-bold mb-4">Detalii asigurare CMR</h1>

    <p><b>Camion:</b> <?= htmlspecialchars($cmr['numar_inmatriculare']) ?></p>
    <p><b>Perioadă:</b> <?= htmlspecialchars($cmr['data_start']) ?> → <?= htmlspecialchars($cmr['data_end']) ?></p>
    <p><b>Valoare:</b> <?= number_format($cmr['valoare'],2) ?> lei</p>
    <p><b>Număr poliță:</b> <?= htmlspecialchars($cmr['nr_polita'] ?: "-") ?></p>

    <?php if ($cmr['fisier']): ?>
        <p class="mt-4">
            <b>Fișier poliță:</b>
            <a href="<?= htmlspecialchars($cmr['fisier']) ?>" target="_blank"
               class="text-blue-600 underline">
               Deschide
            </a>
        </p>
    <?php endif; ?>

    <div class="mt-6">
        <a href="/flotatrans/modules/Masini/view.php?id=<?= $cmr['masina_id'] ?>"
           class="text-blue-600 underline">
            ← Înapoi la camion
        </a>
    </div>

</div>
</body>
</html>
