<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$sofer_id = $_GET['id'] ?? 0;

// verificare sofer existent
$stmt = $conn->prepare("SELECT * FROM soferi WHERE id=? LIMIT 1");
$stmt->bind_param("i", $sofer_id);
$stmt->execute();
$sofer = $stmt->get_result()->fetch_assoc();

if (!$sofer) die("Șoferul nu există.");

// adăugare amendă
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $valoare = $_POST['valoare'] ?? 0;
    $data = $_POST['data_amenda'] ?? "";
    $descriere = trim($_POST['descriere']);

    if ($valoare <= 0) $errors[] = "Introdu valoarea amenzii.";
    if (!$data) $errors[] = "Selectează data amenzii.";

    if (empty($errors)) {

        $stmt = $conn->prepare("
            INSERT INTO soferi_amenzi (sofer_id, valoare, data_amenda, descriere)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->bind_param("idss", $sofer_id, $valoare, $data, $descriere);
        $stmt->execute();

        addLog($conn, "Amendă adăugată", "Șofer ID $sofer_id, valoare: $valoare");

        header("Location: amenzi?id=$sofer_id&added=1");
        exit();
    }
}

// listare amenzi
$amenzi = $conn->query("
    SELECT * FROM soferi_amenzi
    WHERE sofer_id = $sofer_id
    ORDER BY data_amenda DESC
");

// total
$total = $conn->query("
    SELECT SUM(valoare) AS t FROM soferi_amenzi WHERE sofer_id=$sofer_id
")->fetch_assoc()['t'] ?? 0;
?>
<!DOCTYPE html>
<html>
<head>
    <title>Amenzi Șofer</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-4xl">

<h1 class="text-3xl font-bold mb-6">
    Amenzi – <?= htmlspecialchars($sofer['nume']) ?>
</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<div class="bg-white p-5 rounded shadow mb-6">

    <h2 class="text-xl font-semibold mb-4">Adaugă amendă</h2>

    <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4">

        <div>
            <label>Valoare</label>
            <input type="number" step="0.01" name="valoare" class="w-full p-2 border rounded">
        </div>

        <div>
            <label>Data</label>
            <input type="date" name="data_amenda" class="w-full p-2 border rounded">
        </div>

        <div class="md:col-span-3">
            <label>Descriere</label>
            <textarea name="descriere" class="w-full p-2 border rounded" rows="2"></textarea>
        </div>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 mt-2">
            Adaugă
        </button>

    </form>
</div>

<div class="bg-white shadow rounded-lg p-5">
    <h2 class="text-xl font-bold mb-3">Lista amenzilor</h2>

    <p class="mb-3 font-semibold">
        Total amenzi: <span class="text-red-600"><?= number_format($total, 2) ?> lei</span>
    </p>

    <table class="min-w-full text-sm">
        <thead class="bg-gray-200">
            <tr>
                <th class="p-3">Data</th>
                <th>Valoare</th>
                <th>Descriere</th>
                <th class="text-center">Acțiuni</th>
            </tr>
        </thead>
        <tbody class="divide-y">
            <?php while ($a = $amenzi->fetch_assoc()): ?>
                <tr>
                    <td class="p-3"><?= $a['data_amenda'] ?></td>
                    <td class="p-3"><?= number_format($a['valoare'], 2) ?> lei</td>
                    <td class="p-3"><?= nl2br(htmlspecialchars($a['descriere'])) ?></td>

                    <td class="p-3 text-center">
                        <?php if ($_SESSION['user']['role'] === 'admin'): ?>
                        <a href="delete_amenda.php?id=<?= $a['id'] ?>&sofer=<?= $sofer_id ?>"
                           onclick="return confirm('Ștergi amenda?')"
                           class="text-red-600 hover:underline">Șterge</a>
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
