<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$id = $_GET['id'] ?? 0;

// Preluăm devizul
$sql = "
    SELECT d.*, 
           m.numar_inmatriculare AS camion_nr,
           r.numar_inmatriculare AS remorca_nr,
           u.name AS user_name
    FROM devize d
    LEFT JOIN masini m ON d.masina_id = m.id
    LEFT JOIN remorci r ON d.remorca_id = r.id
    LEFT JOIN users u ON d.introdus_de = u.id
    WHERE d.id = $id
    LIMIT 1
";

$deviz = $conn->query($sql)->fetch_assoc();

if (!$deviz) die("Devizul nu există.");

// Preluăm pozițiile din deviz
$lines = $conn->query("
    SELECT * FROM deviz_linii 
    WHERE deviz_id = $id 
    ORDER BY nr ASC
");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Deviz #<?= $deviz['numar_deviz'] ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto my-10 max-w-4xl bg-white p-8 rounded shadow">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Deviz #<?= $deviz['numar_deviz'] ?></h1>
        <div class="space-x-3">
            <a href="/flotatrans/modules/Devize/generate_pdf.php?id=<?= $deviz['id'] ?>"
               class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700">📄 PDF</a>

            <a href="/flotatrans/Devize/edit?id=<?= $deviz['id'] ?>"
               class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">✏ Editează</a>

            <a href="/flotatrans/Devize/delete?id=<?= $deviz['id'] ?>"
               onclick="return confirm('Ștergi acest deviz?')"
               class="bg-red-700 text-white px-4 py-2 rounded hover:bg-red-800">🗑 Șterge</a>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-6 mb-8 text-sm">
        <div>
            <h2 class="font-bold mb-2 text-lg">Client</h2>
            <p><b>Nume:</b> <?= htmlspecialchars($deviz['client']) ?></p>
            <p><b>Adresă:</b> <?= htmlspecialchars($deviz['client_adresa']) ?></p>
            <p><b>Județ:</b> <?= htmlspecialchars($deviz['client_judet']) ?></p>
        </div>

        <div>
            <h2 class="font-bold mb-2 text-lg">Vehicul</h2>

            <?php if ($deviz['masina_id']): ?>
                <p><b>Tip:</b> Camion</p>
                <p><b>Număr auto:</b> <?= $deviz['camion_nr'] ?></p>
            <?php else: ?>
                <p><b>Tip:</b> Remorcă</p>
                <p><b>Număr auto:</b> <?= $deviz['remorca_nr'] ?></p>
            <?php endif; ?>

            <p><b>Data deviz:</b> <?= $deviz['data'] ?></p>
            <p><b>Introdus de:</b> <?= $deviz['user_name'] ?></p>
        </div>
    </div>

    <hr class="my-6">

    <h2 class="font-bold mb-2 text-lg">Lucrări solicitate</h2>
    <div class="p-3 border rounded bg-gray-50 mb-4">
        <?= nl2br(htmlspecialchars($deviz['lucrari_solicitate'])) ?>
    </div>

    <h2 class="font-bold mb-2 text-lg">Lucrări propuse</h2>
    <div class="p-3 border rounded bg-gray-50 mb-4">
        <?= nl2br(htmlspecialchars($deviz['lucrari_propuse'])) ?>
    </div>

    <h2 class="font-bold mb-2 text-lg">Piese furnizate de client</h2>
    <div class="p-3 border rounded bg-gray-50 mb-4">
        <?= nl2br(htmlspecialchars($deviz['piese_client'])) ?>
    </div>

    <hr class="my-6">

    <h2 class="font-bold mb-3 text-lg">Detalii deviz</h2>

    <div class="overflow-x-auto">
        <table class="w-full text-sm border">
            <thead class="bg-gray-200">
                <tr>
                    <th class="p-2 border">Nr</th>
                    <th class="p-2 border text-left">Denumire lucrare / piesă</th>
                    <th class="p-2 border">Buc</th>
                    <th class="p-2 border">Preț unitar</th>
                    <th class="p-2 border">Valoare piese</th>
                    <th class="p-2 border">Manoperă</th>
                    <th class="p-2 border">Total</th>
                </tr>
            </thead>
            <tbody>
            <?php while ($l = $lines->fetch_assoc()): ?>
                <tr>
                    <td class="border p-2 text-center"><?= $l['nr'] ?></td>
                    <td class="border p-2"><?= htmlspecialchars($l['denumire']) ?></td>
                    <td class="border p-2 text-center"><?= $l['buc'] ?></td>
                    <td class="border p-2 text-right"><?= number_format($l['pret_unitar'], 2) ?></td>
                    <td class="border p-2 text-right"><?= number_format($l['valoare_piese'], 2) ?></td>
                    <td class="border p-2 text-right"><?= number_format($l['manopera'], 2) ?></td>
                    <td class="border p-2 text-right font-semibold"><?= number_format($l['total'], 2) ?></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <div class="mt-6 text-right text-lg">
        <p><b>Avans:</b> <?= number_format($deviz['avans'], 2) ?> lei</p>
        <p><b>Total general:</b> <?= number_format($deviz['total_general'], 2) ?> lei</p>
    </div>

</div>

</body>
</html>
