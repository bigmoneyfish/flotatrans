<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$id = (int)($_GET['id'] ?? 0);
$alim = $conn->query("SELECT * FROM alimentari_remorci WHERE id=$id")->fetch_assoc();
if (!$alim) die("Alimentarea nu există.");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $stmt = $conn->prepare("
        UPDATE alimentari_remorci
        SET data_alimentare=?, cantitate=?, pret=?, ore_tk=?
        WHERE id=?
    ");
    $stmt->bind_param(
        "sddsi",
        $_POST['data_alimentare'],
        $_POST['cantitate'],
        $_POST['pret'],
        $_POST['ore_tk'],
        $id
    );
    $stmt->execute();

    header("Location: list_alimentari.php?remorca_id=".$alim['remorca_id']);
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body>
<?php include "../../../layout/header.php"; ?>

<div class="max-w-xl mx-auto mt-10 bg-white p-6 rounded shadow">
<h1 class="text-xl font-bold mb-4">Editează alimentare</h1>

<form method="POST" class="space-y-4">
<input type="date" name="data_alimentare" value="<?= $alim['data_alimentare'] ?>" class="w-full border p-2 rounded">
<input type="number" step="0.01" name="cantitate" value="<?= $alim['cantitate'] ?>" class="w-full border p-2 rounded">
<input type="number" step="0.01" name="pret" value="<?= $alim['pret'] ?>" class="w-full border p-2 rounded">
<input type="number" step="0.01" name="ore_tk" value="<?= $alim['ore_tk'] ?>" class="w-full border p-2 rounded">

<button class="bg-blue-600 text-white px-4 py-2 rounded">Salvează</button>
</form>
</div>
</body>
</html>
