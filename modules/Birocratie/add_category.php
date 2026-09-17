<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole("admin");

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nume = trim($_POST['nume'] ?? '');

    if (!$nume) {
        $errors[] = "Numele categoriei este obligatoriu.";
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO birocratie_categorii (nume)
            VALUES (?)
        ");
        $stmt->bind_param("s", $nume);
        $stmt->execute();

        if (function_exists('addLog')) {
            addLog($conn, "Categorie birocratie adăugată", "Nume: $nume");
        }

        header("Location: /flotatrans/Birocratie/index?cat_added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Adaugă categorie</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-lg bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Adaugă categorie</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <label class="block mb-2 font-semibold">Nume categorie</label>
        <input type="text" name="nume"
               value="<?= htmlspecialchars($_POST['nume'] ?? '') ?>"
               class="w-full p-2 border rounded mb-4">

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Salvează
        </button>

        <a href="/flotatrans/Birocratie/index"
           class="ml-2 text-gray-600 hover:underline">
            Renunță
        </a>
    </form>

</div>
</body>
</html>
