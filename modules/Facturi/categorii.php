<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

// Adăugare categorie
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['nume'])) {
    $nume = trim($_POST['nume']);
    if ($nume !== "") {
        $stmt = $conn->prepare("INSERT INTO birocratie_categorii (nume) VALUES (?)");
        $stmt->bind_param("s", $nume);
        $stmt->execute();
    }
    header("Location: categorii.php");
    exit();
}

// Ștergere categorie
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM birocratie_categorii WHERE id=$id");
    header("Location: categorii.php");
    exit();
}

$cats = $conn->query("SELECT * FROM birocratie_categorii ORDER BY nume ASC");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Categorii Facturi</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Categorii Facturi</h1>

    <form method="POST" class="flex gap-3 mb-6">
        <input type="text" name="nume" placeholder="Nume categorie"
               class="p-2 border rounded flex-1" required>
        <button class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
            Adaugă
        </button>
    </form>

    <table class="w-full text-sm">
        <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
            <tr>
                <th class="p-2 text-left">Categorie</th>
                <th class="p-2 text-center">Acțiuni</th>
            </tr>
        </thead>
        <tbody class="divide-y">
            <?php while($c = $cats->fetch_assoc()): ?>
            <tr>
                <td class="p-2"><?= htmlspecialchars($c['nume']) ?></td>
                <td class="p-2 text-center">
                    <a href="?delete=<?= $c['id'] ?>"
                       onclick="return confirm('Ștergi categoria?')"
                       class="text-red-600 hover:underline">Șterge</a>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

</div>

</body>
</html>
