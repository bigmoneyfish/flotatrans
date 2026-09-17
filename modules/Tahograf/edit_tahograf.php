<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

function tableExists(mysqli $conn, string $table): bool {
    $stmt = $conn->prepare(
        "SELECT 1
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name = ?
         LIMIT 1"
    );
    $stmt->bind_param("s", $table);
    $stmt->execute();
    $res = $stmt->get_result();
    return $res && $res->num_rows > 0;
}


$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM tahograf_camion WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$th = $stmt->get_result()->fetch_assoc();

if (!$th) die("Tahograful nu există.");

$history = [];
if (tableExists($conn, 'tahograf_camion_history')) {
    $stmtH = $conn->prepare("
        SELECT h.data_desc, h.created_at, u.name AS user_name
        FROM tahograf_camion_history h
        LEFT JOIN users u ON h.created_by = u.id
        WHERE h.tahograf_id = ?
        ORDER BY h.created_at DESC, h.id DESC
    ");
    $stmtH->bind_param("i", $id);
    $stmtH->execute();
    $history = $stmtH->get_result()->fetch_all(MYSQLI_ASSOC);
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

        $oldDate = $th['data_ultima_desc'];

        $stmt = $conn->prepare("
            UPDATE tahograf_camion
            SET camion_id=?, data_ultima_desc=?, urmatoare_desc=?, observatii=?
            WHERE id=?
        ");
        $stmt->bind_param("isssi",
            $camion_id,
            $data_ultima,
            $urmatoare,
            $obs,
            $id
        );
        $stmt->execute();

        // memorie: păstrează istoricul descărcărilor
        if ($data_ultima !== $oldDate && tableExists($conn, 'tahograf_camion_history')) {
            $stmtIns = $conn->prepare("INSERT INTO tahograf_camion_history (tahograf_id, data_desc, created_by) VALUES (?, ?, ?)");
            $uid = (int)($_SESSION['user']['id'] ?? 0);
            $stmtIns->bind_param("isi", $id, $data_ultima, $uid);
            $stmtIns->execute();
        }

        addLog($conn, "Tahograf camion modificat",
            "ID: $id, Camion ID: $camion_id, Ultima desc: $data_ultima, Următoarea: $urmatoare");

        header("Location: /flotatrans/Tahograf/tahografe?updated=1");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Editează Tahograf Camion</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Editează tahograf camion</h1>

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
                <option value="<?= $m['id'] ?>" <?= $th['camion_id']==$m['id']?'selected':'' ?>>
                    <?= $m['numar_inmatriculare'] ?>
                </option>
            <?php endwhile; ?>
        </select>

        <label class="font-semibold">Data ultimei descărcări *</label>
        <input type="date" name="data_ultima_desc" value="<?= $th['data_ultima_desc'] ?>"
               class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Observații</label>
        <textarea name="observatii" class="w-full p-2 border rounded mb-4" rows="3"><?= htmlspecialchars($th['observatii']) ?></textarea>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Actualizează tahograful
        </button>

    </form>

    <?php if (!empty($history)): ?>
        <hr class="my-6">
        <h2 class="text-lg font-semibold mb-3">Istoric descărcări</h2>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                <tr class="bg-gray-100">
                    <th class="text-left p-2">Data descărcării</th>
                    <th class="text-left p-2">Înregistrat la</th>
                    <th class="text-left p-2">De către</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($history as $h): ?>
                    <tr class="border-t">
                        <td class="p-2"><?= htmlspecialchars($h['data_desc']) ?></td>
                        <td class="p-2"><?= htmlspecialchars($h['created_at']) ?></td>
                        <td class="p-2"><?= htmlspecialchars($h['user_name'] ?: '-') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

</div>
</body>
</html>
