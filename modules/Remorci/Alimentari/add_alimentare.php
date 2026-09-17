<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$remorca_id = (int)($_GET['remorca_id'] ?? 0);
if (!$remorca_id) die("Remorcă invalidă.");

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $data = $_POST['data_alimentare'] ?? null;
    $cantitate = $_POST['cantitate'] ?? null;
    $pret = $_POST['pret'] ?? null;
    $ore_tk = $_POST['ore_tk'] ?: null;

    if (!$data) $errors[] = "Data este obligatorie.";
    if (!$cantitate) $errors[] = "Cantitatea este obligatorie.";
    if (!$pret) $errors[] = "Prețul este obligatoriu.";

    if (!$errors) {
        $stmt = $conn->prepare("
            INSERT INTO alimentari_remorci
            (remorca_id, data_alimentare, cantitate, pret, ore_tk)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("isdds",
            $remorca_id,
            $data,
            $cantitate,
            $pret,
            $ore_tk
        );
        $stmt->execute();

        header("Location: list_alimentari.php?remorca_id=$remorca_id");
        exit;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Adaugă alimentare</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../../layout/header.php"; ?>

<div class="max-w-xl mx-auto mt-10 bg-white p-6 rounded shadow">
<h1 class="text-xl font-bold mb-4">Adaugă alimentare</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 mb-4">
<?= implode("<br>", $errors) ?>
</div>
<?php endif; ?>

<form method="POST" class="space-y-4">
<input type="date" name="data_alimentare" class="w-full border p-2 rounded">
<input type="number" step="0.01" name="cantitate" placeholder="Cantitate" class="w-full border p-2 rounded">
<input type="number" step="0.01" name="pret" placeholder="Preț" class="w-full border p-2 rounded">
<input type="number" step="0.01" name="ore_tk" placeholder="Ore TK" class="w-full border p-2 rounded">

<button class="bg-blue-600 text-white px-4 py-2 rounded">Salvează</button>
</form>
</div>
</body>
</html>
