<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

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

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nume = trim($_POST['nume_sofer']);
    $data_ultima = $_POST['data_ultima_desc'] ?? null;
    $obs = trim($_POST['observatii']);

    if (!$nume) $errors[] = "Numele șoferului este obligatoriu.";
    if (!$data_ultima) $errors[] = "Data ultimei descărcări este obligatorie.";

    if (empty($errors)) {

        $dt = new DateTime($data_ultima);
        $dt->modify('+28 days');
        $urmatoare = $dt->format('Y-m-d');

        $stmt = $conn->prepare("
            INSERT INTO carduri_tahograf (nume_sofer, data_ultima_desc, urmatoare_desc, observatii, introdus_de)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("ssssi",
            $nume,
            $data_ultima,
            $urmatoare,
            $obs,
            $_SESSION['user']['id']
        );
        $stmt->execute();
        $id = $conn->insert_id;

        // memorie: salvează prima descărcare în istoric (dacă tabelul există)
        if (tableExists($conn, 'carduri_tahograf_history')) {
            $stmtIns = $conn->prepare("INSERT INTO carduri_tahograf_history (card_id, data_desc, created_by) VALUES (?, ?, ?)");
            $uid = (int)($_SESSION['user']['id'] ?? 0);
            $stmtIns->bind_param("isi", $id, $data_ultima, $uid);
            $stmtIns->execute();
        }

        addLog($conn, "Card tahograf adaugat",
            "ID: $id, Șofer: $nume, Ultima desc: $data_ultima, Următoarea: $urmatoare");

        header("Location: /flotatrans/Tahograf/carduri?added=1");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Adaugă Card Tahograf</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Adaugă card tahograf</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <label class="font-semibold">Nume șofer *</label>
        <input type="text" name="nume_sofer" class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Data ultimei descărcări *</label>
        <input type="date" name="data_ultima_desc" class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Observații</label>
        <textarea name="observatii" class="w-full p-2 border rounded mb-4" rows="3"></textarea>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Salvează cardul
        </button>
    </form>

</div>
</body>
</html>
