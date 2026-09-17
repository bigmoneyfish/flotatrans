<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireAdmin();

$conn->query("
    CREATE TABLE IF NOT EXISTS daune_categorii (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nume VARCHAR(50) NOT NULL UNIQUE
    )
");
$chk = $conn->query("SELECT COUNT(*) AS c FROM daune_categorii")->fetch_assoc();
if ((int)$chk['c'] === 0) {
    $conn->query("INSERT INTO daune_categorii (nume) VALUES ('RCA'), ('CASCO')");
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['nume'])) {
    $nume = trim($_POST['nume']);
    if (!$nume) {
        $errors[] = "Numele categoriei este obligatoriu.";
    } else {
        $stmt = $conn->prepare("INSERT IGNORE INTO daune_categorii (nume) VALUES (?)");
        $stmt->bind_param("s", $nume);
        $stmt->execute();
        if ($stmt->affected_rows === 0) {
            $errors[] = "Categoria \"$nume\" există deja.";
        } else {
            addLog($conn, "Categorie daună adăugată", "Nume: $nume");
            header("Location: /flotatrans/modules/Masini/daune_categorii.php?added=1");
            exit();
        }
    }
}

if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    // pastram categoriile existente pe daunele deja inregistrate - stergem doar din lista de optiuni
    $stmt = $conn->prepare("DELETE FROM daune_categorii WHERE id=?");
    $stmt->bind_param("i", $delId);
    $stmt->execute();
    header("Location: /flotatrans/modules/Masini/daune_categorii.php?deleted=1");
    exit();
}

$categorii = $conn->query("SELECT * FROM daune_categorii ORDER BY nume");
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Categorii daune</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-lg bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Categorii daune</h1>

    <?php if (isset($_GET['added'])): ?>
        <div class="bg-green-100 text-green-800 p-3 rounded mb-4">Categorie adăugată.</div>
    <?php endif; ?>
    <?php if (isset($_GET['deleted'])): ?>
        <div class="bg-red-100 text-red-800 p-3 rounded mb-4">Categorie ștearsă.</div>
    <?php endif; ?>
    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• " . htmlspecialchars($e) . "<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST" class="flex gap-2 mb-6">
        <input type="text" name="nume" placeholder="ex: Amendă, Parbriz spart, Furt roți"
               class="flex-1 border p-2 rounded" required>
        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Adaugă
        </button>
    </form>

    <div class="divide-y border rounded">
        <?php while ($c = $categorii->fetch_assoc()): ?>
            <div class="flex justify-between items-center px-3 py-2">
                <span><?= htmlspecialchars($c['nume']) ?></span>
                <a href="?delete=<?= $c['id'] ?>"
                   onclick="return confirm('Ștergi categoria \'<?= htmlspecialchars($c['nume'], ENT_QUOTES) ?>\'? Daunele deja înregistrate cu acest tip nu se modifică.')"
                   class="text-red-600 hover:underline text-sm">Șterge</a>
            </div>
        <?php endwhile; ?>
    </div>

    <a href="/flotatrans/Masini/list" class="inline-block mt-6 text-blue-600 hover:underline text-sm">← Înapoi la mașini</a>

</div>
</body>
</html>
