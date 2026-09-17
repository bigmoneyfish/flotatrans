<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nume = trim($_POST['nume']);
    $cnp = trim($_POST['cnp']);
    $contract = trim($_POST['nr_contract']);
    $telefon = trim($_POST['telefon']);
    $data_ang = $_POST['data_angajare'];

    if (!$nume) $errors[] = "Numele este obligatoriu.";
    if (strlen($cnp) != 13) $errors[] = "CNP-ul trebuie să aibă 13 cifre.";
    if (!$data_ang) $errors[] = "Selectează data angajării.";

    if (empty($errors)) {

        $stmt = $conn->prepare("
            INSERT INTO soferi (nume, cnp, nr_contract, telefon, data_angajare)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("sssss", $nume, $cnp, $contract, $telefon, $data_ang);
        $stmt->execute();
        $id = $conn->insert_id;

        addLog($conn, "Șofer adăugat", "ID $id, Nume: $nume");

        header("Location: list?added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Adaugă Șofer</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Adaugă Șofer</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-600 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">

    <label class="font-semibold">Nume *</label>
    <input type="text" name="nume" class="w-full p-2 border rounded mb-4">

    <label class="font-semibold">CNP *</label>
    <input type="text" name="cnp" class="w-full p-2 border rounded mb-4">

    <label class="font-semibold">Număr contract</label>
    <input type="text" name="nr_contract" class="w-full p-2 border rounded mb-4">

    <label class="font-semibold">Telefon</label>
    <input type="text" name="telefon" class="w-full p-2 border rounded mb-4">

    <label class="font-semibold">Data angajării *</label>
    <input type="date" name="data_angajare" class="w-full p-2 border rounded mb-4">

    <button class="bg-blue-600 text-white px-4 py-2 rounded">
        Salvează
    </button>

</form>

</div>
</body>
</html>
