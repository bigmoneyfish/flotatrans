<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$id = $_GET['id'] ?? 0;
$id = (int)$id;

$stmt = $conn->prepare("
    SELECT d.*, m.numar_inmatriculare
    FROM daune_masini d
    LEFT JOIN masini m ON m.id = d.masina_id
    WHERE d.id = ?
    LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$dauna = $stmt->get_result()->fetch_assoc();

if (!$dauna) {
    die("Dauna nu există.");
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Detalii daună</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

    <h1 class="text-2xl font-bold mb-4">Detalii daună</h1>

    <p><b>Camion:</b> <?= htmlspecialchars($dauna['numar_inmatriculare']) ?></p>
    <p><b>Tip:</b> <?= htmlspecialchars($dauna['tip']) ?></p>
    <p><b>Data daună:</b> <?= htmlspecialchars($dauna['data_daunei']) ?></p>
    <p><b>Valoare:</b> <?= $dauna['valoare'] ? number_format($dauna['valoare'],2)." lei" : "-" ?></p>
    <p><b>Status:</b> <?= ucfirst($dauna['status']) ?></p>

    <p class="mt-3"><b>Descriere:</b><br>
        <?= nl2br(htmlspecialchars($dauna['descriere'])) ?>
    </p>

    <?php if ($dauna['fisier']): ?>
        <p class="mt-4">
            <b>Fișier:</b>
            <a href="<?= htmlspecialchars($dauna['fisier']) ?>" target="_blank"
               class="text-blue-600 underline">
               Deschide
            </a>
        </p>
    <?php endif; ?>

    <div class="mt-6">
        <a href="/flotatrans/modules/Masini/view.php?id=<?= $dauna['masina_id'] ?>"
           class="text-blue-600 underline">
            ← Înapoi la camion
        </a>
    </div>

</div>
</body>
</html>
