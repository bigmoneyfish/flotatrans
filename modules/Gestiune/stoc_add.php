<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin"); // doar admin poate adăuga stoc

$id = $_GET['id'] ?? 0;

// Preluăm obiectul
$stmt = $conn->prepare("SELECT * FROM obiecte_gestiune WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$obiect = $stmt->get_result()->fetch_assoc();

if (!$obiect) {
    die("Obiectul nu există.");
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $cantitate = intval($_POST['cantitate']);

    if ($cantitate <= 0) {
        $errors[] = "Introduceți o cantitate validă.";
    }

    if (empty($errors)) {

        $uid = $_SESSION['user']['id'];

        // 1. Inserăm mișcarea
        $stmt = $conn->prepare("
            INSERT INTO obiecte_gestiune_miscari 
            (obiect_id, tip, cantitate, user_id)
            VALUES (?, 'intrare', ?, ?)
        ");
        $stmt->bind_param("iii", $id, $cantitate, $uid);
        $stmt->execute();

        // 2. Actualizăm stocul curent
        $conn->query("
            UPDATE obiecte_gestiune 
            SET stoc_curent = stoc_curent + $cantitate
            WHERE id = $id
        ");

        addLog($conn, "Stoc adăugat", "Obiect ID: $id, Cantitate: $cantitate");

        header("Location: /flotatrans/Gestiune/stoc?id=$id&add=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Adaugă stoc – <?= htmlspecialchars($obiect['nume']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">
    Adaugă stoc – <?= htmlspecialchars($obiect['nume']) ?>
</h1>

<?php if ($errors): ?>
<div class="bg-red-200 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST" class="space-y-4">

    <div>
        <label>Cantitate adăugată</label>
        <input type="number" name="cantitate" class="w-full p-2 border rounded" required>
    </div>

    <button class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
        Adaugă în stoc
    </button>

</form>

</div>

</body>
</html>
