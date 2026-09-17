<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$err = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $cant = floatval($_POST['cantitate']);
    $descr = trim($_POST['descriere']);

    if ($cant <= 0) $err = "Cantitate invalidă.";

    if (!$err) {
        $stmt = $conn->prepare("INSERT INTO adblue_stoc (cantitate, descriere) VALUES (?, ?)");
        $stmt->bind_param("ds", $cant, $descr);
        $stmt->execute();

        header("Location: index.php?added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Adaugă AdBlue</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Adaugă stoc AdBlue</h1>

<?php if ($err): ?>
<div class="bg-red-200 text-red-800 p-3 rounded mb-4"><?= $err ?></div>
<?php endif; ?>

<form method="POST">

<label>Cantitate (L)</label>
<input type="number" step="0.01" name="cantitate" class="w-full p-2 border rounded mb-4" required>

<label>Descriere (opțional)</label>
<input type="text" name="descriere" class="w-full p-2 border rounded mb-4">

<button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
    Salvează
</button>

</form>

</div>
</body>
</html>
