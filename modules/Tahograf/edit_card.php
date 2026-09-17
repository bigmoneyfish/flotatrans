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

$stmt = $conn->prepare("SELECT * FROM carduri_tahograf WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$card = $stmt->get_result()->fetch_assoc();

if (!$card) die("Cardul nu există.");

$errors = [];
$history = [];

if (tableExists($conn, 'carduri_tahograf_history')) {
    $stmtH = $conn->prepare("\n        SELECT h.data_desc, h.created_at, u.name AS user_name\n        FROM carduri_tahograf_history h\n        LEFT JOIN users u ON h.created_by = u.id\n        WHERE h.card_id = ?\n        ORDER BY h.created_at DESC, h.id DESC\n    ");
    $stmtH->bind_param("i", $id);
    $stmtH->execute();
    $history = $stmtH->get_result()->fetch_all(MYSQLI_ASSOC);
}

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

        $oldDate = $card['data_ultima_desc'];

        $stmt = $conn->prepare("
            UPDATE carduri_tahograf
            SET nume_sofer=?, data_ultima_desc=?, urmatoare_desc=?, observatii=?
            WHERE id=?
        ");
        $stmt->bind_param("ssssi",
            $nume,
            $data_ultima,
            $urmatoare,
            $obs,
            $id
        );
        $stmt->execute();

        // memorie: păstrează istoricul descărcărilor
        if ($data_ultima !== $oldDate && tableExists($conn, 'carduri_tahograf_history')) {
            $stmtIns = $conn->prepare("INSERT INTO carduri_tahograf_history (card_id, data_desc, created_by) VALUES (?, ?, ?)");
            $uid = (int)($_SESSION['user']['id'] ?? 0);
            $stmtIns->bind_param("isi", $id, $data_ultima, $uid);
            $stmtIns->execute();
        }

        addLog($conn, "Card tahograf modificat",
            "ID: $id, Șofer: $nume, Ultima desc: $data_ultima, Următoarea: $urmatoare");

        header("Location: /flotatrans/Tahograf/carduri?updated=1");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Editează Card Tahograf</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Editează card tahograf</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <label class="font-semibold">Nume șofer *</label>
        <input type="text" name="nume_sofer" value="<?= htmlspecialchars($card['nume_sofer']) ?>"
               class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Data ultimei descărcări *</label>
        <input type="date" name="data_ultima_desc" value="<?= $card['data_ultima_desc'] ?>"
               class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Observații</label>
        <textarea name="observatii" class="w-full p-2 border rounded mb-4" rows="3"><?= htmlspecialchars($card['observatii']) ?></textarea>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Actualizează cardul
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
