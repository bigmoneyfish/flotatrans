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

$masini = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $camion_id = $_POST['camion_id'] ?? null;
    $data_ultima = $_POST['data_ultima_desc'] ?? null;
    $obs = trim($_POST['observatii']);

    if (!$camion_id) $errors[] = "Selectează camionul.";
    if (!$data_ultima) $errors[] = "Data ultimei descărcări este obligatorie.";

    if (empty($errors)) {

        $dt = new DateTime($data_ultima);
        $dt->modify('+90 days');
        $urmatoare = $dt->format('Y-m-d');

        $stmt = $conn->prepare("
            INSERT INTO tahograf_camion (camion_id, data_ultima_desc, urmatoare_desc, observatii, introdus_de)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("isssi",
            $camion_id,
            $data_ultima,
            $urmatoare,
            $obs,
            $_SESSION['user']['id']
        );
        $stmt->execute();
        $id = $conn->insert_id;

        // memorie: salvează prima descărcare în istoric (dacă tabelul există)
        if (tableExists($conn, 'tahograf_camion_history')) {
            $stmtIns = $conn->prepare("INSERT INTO tahograf_camion_history (tahograf_id, data_desc, created_by) VALUES (?, ?, ?)");
            $uid = (int)($_SESSION['user']['id'] ?? 0);
            $stmtIns->bind_param("isi", $id, $data_ultima, $uid);
            $stmtIns->execute();
        }
        addLog($conn, "Tahograf camion adaugat",
            "ID: $id, Camion ID: $camion_id, Ultima desc: $data_ultima, Următoarea: $urmatoare");

        header("Location: /flotatrans/Tahograf/tahografe?added=1");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Adaugă Tahograf Camion</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Adaugă tahograf camion</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label class="font-semibold">Camion *</label>
        <select name="camion_id" class="w-full p-2 border rounded mb-4" required>
            <option value="">-- selectează camion --</option>
            <?php while ($m = $masini->fetch_assoc()): ?>
                <option value="<?= $m['id'] ?>"><?= $m['numar_inmatriculare'] ?></option>
            <?php endwhile; ?>
        </select>

        <label class="font-semibold">Data ultimei descărcări *</label>
        <input type="date" name="data_ultima_desc" class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Observații</label>
        <textarea name="observatii" class="w-full p-2 border rounded mb-4" rows="3"></textarea>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Salvează tahograful
        </button>

    </form>

</div>
</body>
</html>
