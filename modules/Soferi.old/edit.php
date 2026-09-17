<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

// doar admin poate edita
if ($_SESSION['user']['role'] !== 'admin') {
    die("Acces restricționat.");
}

$id = $_GET['id'] ?? 0;

// Preluăm șoferul
$stmt = $conn->prepare("SELECT * FROM soferi WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$sofer = $stmt->get_result()->fetch_assoc();

if (!$sofer) {
    die("Șoferul nu există.");
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nume = trim($_POST['nume']);
    $cnp = trim($_POST['cnp']);
    $contract = trim($_POST['nr_contract']);
    $telefon = trim($_POST['telefon']);
    $data_ang = $_POST['data_angajare'];
    $activ = isset($_POST['activ']) ? 1 : 0;

    if (!$nume) $errors[] = "Numele este obligatoriu.";
    if (strlen($cnp) != 13) $errors[] = "CNP-ul trebuie să aibă 13 cifre.";

    if (empty($errors)) {

        $stmt = $conn->prepare("
            UPDATE soferi
            SET nume=?, cnp=?, nr_contract=?, telefon=?, data_angajare=?, activ=?
            WHERE id=?
        ");
        $stmt->bind_param("ssssiii", $nume, $cnp, $contract, $telefon, $data_ang, $activ, $id);
        $stmt->execute();

        addLog($conn, "Șofer modificat", "ID $id, nume nou: $nume");

        header("Location: list?updated=1");
        exit();
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Editează Șofer</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Editează Șofer</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">

    <label class="font-semibold">Nume</label>
    <input type="text" name="nume" class="w-full p-2 border rounded mb-4"
           value="<?= htmlspecialchars($sofer['nume']) ?>">

    <label class="font-semibold">CNP</label>
    <input type="text" name="cnp" class="w-full p-2 border rounded mb-4"
           value="<?= htmlspecialchars($sofer['cnp']) ?>">

    <label class="font-semibold">Număr contract</label>
    <input type="text" name="nr_contract" class="w-full p-2 border rounded mb-4"
           value="<?= htmlspecialchars($sofer['nr_contract']) ?>">

    <label class="font-semibold">Telefon</label>
    <input type="text" name="telefon" class="w-full p-2 border rounded mb-4"
           value="<?= htmlspecialchars($sofer['telefon']) ?>">

    <label class="font-semibold">Data angajării</label>
    <input type="date" name="data_angajare" class="w-full p-2 border rounded mb-4"
           value="<?= htmlspecialchars($sofer['data_angajare']) ?>">

    <label class="flex items-center gap-2 mb-4">
        <input type="checkbox" name="activ" <?= $sofer['activ'] ? "checked" : "" ?>>
        Activ
    </label>

    <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Salvează modificările
    </button>

</form>

</div>
</body>
</html>
