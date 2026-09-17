<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$role = strtolower(trim($_SESSION['user']['role'] ?? ''));
if (!in_array($role, ['admin', 'secretara'], true)) {
    header("Location: /flotatrans/public/no_access.php");
    exit();
}

function tableExists(mysqli $conn, string $table): bool {
    // MariaDB/MySQL: SHOW TABLES nu acceptă placeholder în prepared statements.
    // Folosim INFORMATION_SCHEMA ca să evităm excepțiile "near '?'".
    $stmt = $conn->prepare(
        "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
    );
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $res = $stmt->get_result();
    return (bool)($res && $res->num_rows > 0);
}

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("\n    SELECT t.*, m.numar_inmatriculare AS camion_nr\n    FROM tahograf_camion t\n    LEFT JOIN masini m ON t.camion_id = m.id\n    WHERE t.id=? LIMIT 1\n");
$stmt->bind_param("i", $id);
$stmt->execute();
$th = $stmt->get_result()->fetch_assoc();

if (!$th) {
    die("Tahograful nu există.");
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $confirm = trim($_POST['confirm'] ?? '');
    if ($confirm !== 'STERGE') {
        $errors[] = "Scrie exact STERGE pentru confirmare.";
    }

    if (empty($errors)) {
        if (tableExists($conn, 'tahograf_camion_history')) {
            $stmt = $conn->prepare("DELETE FROM tahograf_camion_history WHERE tahograf_id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
        }

        $stmt = $conn->prepare("DELETE FROM tahograf_camion WHERE id=? LIMIT 1");
        $stmt->bind_param("i", $id);
        $stmt->execute();

        $camion = $th['camion_nr'] ?: ("ID camion: " . $th['camion_id']);
        addLog($conn, "Tahograf camion sters", "ID: $id, Camion: $camion");

        header("Location: /flotatrans/Tahograf/tahografe?deleted=1");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Șterge Tahograf Camion</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">
    <h1 class="text-2xl font-bold mb-2">Șterge tahograf camion</h1>
    <p class="text-gray-700 mb-6">Această acțiune este permanentă.</p>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• " . htmlspecialchars($e) . "<br>"; ?>
        </div>
    <?php endif; ?>

    <div class="bg-gray-50 border rounded p-4 mb-6">
        <div><span class="font-semibold">Camion:</span> <?= htmlspecialchars($th['camion_nr'] ?: ('ID ' . $th['camion_id'])) ?></div>
        <div><span class="font-semibold">Ultima descărcare:</span> <?= htmlspecialchars($th['data_ultima_desc']) ?></div>
        <div><span class="font-semibold">Următoarea:</span> <?= htmlspecialchars($th['urmatoare_desc']) ?></div>
    </div>

    <form method="POST" class="space-y-4">
        <div class="bg-yellow-50 border border-yellow-200 text-yellow-900 p-3 rounded">
            Pentru confirmare, scrie <span class="font-semibold">STERGE</span> mai jos.
        </div>
        <input type="text" name="confirm" class="w-full p-2 border rounded" placeholder="STERGE" />

        <div class="flex gap-2">
            <a href="/flotatrans/Tahograf/tahografe" class="px-4 py-2 rounded border">Renunță</a>
            <button class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700">Șterge</button>
        </div>
    </form>
</div>

</body>
</html>
