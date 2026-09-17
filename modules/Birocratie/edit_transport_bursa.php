<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$isAdmin = ($_SESSION['user']['role'] === 'admin');
if (!$isAdmin) {
    die("Acces interzis");
}

$id = $_GET['id'] ?? null;
if (!ctype_digit($id)) {
    die("ID invalid");
}

$stmt = $conn->prepare("SELECT * FROM birocratie_transport_scanate_bursa WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();

if (!$doc) {
    die("Document inexistent");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $denumire   = trim($_POST['denumire']);
    $descriere  = trim($_POST['descriere']);
    $data_doc   = $_POST['data_doc'];
    $doar_admin = isset($_POST['doar_admin']) ? 1 : 0;

    $stmt = $conn->prepare("
        UPDATE birocratie_transport_scanate_bursa
        SET denumire = ?, descriere = ?, data_doc = ?, doar_admin = ?
        WHERE id = ?
    ");
    $stmt->bind_param("sssii", $denumire, $descriere, $data_doc, $doar_admin, $id);
    $stmt->execute();

    header("Location: /flotatrans/Birocratie/index_transport_bursa");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Editează document transport bursa</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">
    <h1 class="text-2xl font-bold mb-4">Editează document transport bursa</h1>

    <form method="POST" class="space-y-4">
        <input type="text" name="denumire" required
               value="<?= htmlspecialchars($doc['denumire']) ?>"
               class="w-full border p-2 rounded">

        <textarea name="descriere"
                  class="w-full border p-2 rounded"><?= htmlspecialchars($doc['descriere']) ?></textarea>

        <input type="date" name="data_doc" required
               value="<?= $doc['data_doc'] ?>"
               class="w-full border p-2 rounded">

        <label class="flex items-center gap-2">
            <input type="checkbox" name="doar_admin" <?= $doc['doar_admin'] ? 'checked' : '' ?>>
            Doar admin
        </label>

        <button class="bg-indigo-600 text-white px-4 py-2 rounded">
            Salvează modificările
        </button>
    </form>
</div>
</body>
</html>
