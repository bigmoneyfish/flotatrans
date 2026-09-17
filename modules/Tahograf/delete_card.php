<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

// Permite ștergere pentru admin + secretara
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

$stmt = $conn->prepare("SELECT * FROM carduri_tahograf WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$card = $stmt->get_result()->fetch_assoc();

if (!$card) {
    die("Cardul nu există.");
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Confirmare simplă
    $confirm = trim($_POST['confirm'] ?? '');
    if ($confirm !== 'STERGE') {
        $errors[] = "Scrie exact STERGE pentru confirmare.";
    }

    if (empty($errors)) {
        // Șterge întâi istoricul dacă există
        if (tableExists($conn, 'carduri_tahograf_history')) {
            $stmt = $conn->prepare("DELETE FROM carduri_tahograf_history WHERE card_id=?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
        }

        $stmt = $conn->prepare("DELETE FROM carduri_tahograf WHERE id=? LIMIT 1");
        $stmt->bind_param("i", $id);
        $stmt->execute();

        addLog($conn, "Card tahograf sters", "ID: $id, Sofer: {$card['nume_sofer']}");
        header("Location: /flotatrans/Tahograf/carduri?deleted=1");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Șterge Card Tahograf</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">
    <h1 class="text-2xl font-bold mb-2">Șterge card tahograf</h1>
    <p class="text-gray-700 mb-6">Această acțiune este permanentă.</p>

    <div class="bg-gray-50 border rounded p-4 mb-6">
        <div><span class="font-semibold">Șofer:</span> <?= htmlspecialchars($card['nume_sofer']) ?></div>
        <div><span class="font-semibold">Ultima descărcare:</span> <?= htmlspecialchars($card['data_ultima_desc']) ?></div>
        <div><span class="font-semibold">Următoarea:</span> <?= htmlspecialchars($card['urmatoare_desc']) ?></div>
    </div>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• " . htmlspecialchars($e) . "<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST" class="space-y-4">
        <label class="block">
            <span class="font-semibold">Confirmare</span>
            <p class="text-sm text-gray-500">Scrie <span class="font-mono">STERGE</span> ca să confirmi.</p>
            <input type="text" name="confirm" class="w-full p-2 border rounded" placeholder="STERGE" required>
        </label>

        <div class="flex gap-3">
            <button class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700">
                Șterge
            </button>
            <a href="/flotatrans/Tahograf/carduri" class="bg-gray-200 px-4 py-2 rounded hover:bg-gray-300">
                Renunță
            </a>
        </div>
    </form>
</div>

</body>
</html>
