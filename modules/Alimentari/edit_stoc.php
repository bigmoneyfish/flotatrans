<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireAdmin();

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("SELECT * FROM adblue_stoc WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$stoc = $stmt->get_result()->fetch_assoc();

if (!$stoc) {
    die("Intrarea de stoc nu există.");
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $cantitate = $_POST['cantitate'] ?? '';
    $pret = $_POST['pret_litru'] ?? '';
    $factura = $_POST['numar_factura'] ?? '';
    $data = $_POST['data_intrare'] ?? '';

    if ($cantitate <= 0) $errors[] = "Cantitatea trebuie să fie mai mare de 0.";
    if ($pret <= 0) $errors[] = "Prețul trebuie să fie mai mare de 0.";
    if (!$data) $errors[] = "Data este obligatorie.";

    if (empty($errors)) {
        $stmt = $conn->prepare("
            UPDATE adblue_stoc 
            SET cantitate=?, pret_litru=?, numar_factura=?, data_intrare=? 
            WHERE id=?
        ");
        $stmt->bind_param("ddssi", $cantitate, $pret, $factura, $data, $id);
        $stmt->execute();

        header("Location: /flotatrans/modules/Adblue/stoc_list.php?updated=1");
        exit();
    }
}

?>
<!DOCTYPE html>
<html>
<head>
<title>Editare Stoc AdBlue</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

<h1 class="text-2xl font-bold mb-4">✏️ Editează intrare stoc AdBlue</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">

<label class="font-semibold">Cantitate (L)</label>
<input type="number" step="0.01" name="cantitate"
       value="<?= htmlspecialchars($stoc['cantitate']) ?>"
       class="w-full border p-2 rounded mb-4" required>

<label class="font-semibold">Preț / litru</label>
<input type="number" step="0.01" name="pret_litru"
       value="<?= htmlspecialchars($stoc['pret_litru']) ?>"
       class="w-full border p-2 rounded mb-4" required>

<label class="font-semibold">Număr factură</label>
<input type="text" name="numar_factura"
       value="<?= htmlspecialchars($stoc['numar_factura']) ?>"
       class="w-full border p-2 rounded mb-4">

<label class="font-semibold">Data intrării</label>
<input type="date" name="data_intrare"
       value="<?= htmlspecialchars($stoc['data_intrare']) ?>"
       class="w-full border p-2 rounded mb-4" required>

<button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
    Salvează modificările
</button>

</form>

</div>
</body>
</html>
