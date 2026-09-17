<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole("admin");

/* ==========================
   FILTRARE (ADĂUGAT)
   ========================== */

$where = [];
$params = [];
$types  = "";

// filtru actiune
if (!empty($_GET['actiune'])) {
    $where[] = "l.actiune = ?";
    $params[] = $_GET['actiune'];
    $types .= "s";
}

// filtru user
if (!empty($_GET['user_id'])) {
    $where[] = "l.user_id = ?";
    $params[] = (int)$_GET['user_id'];
    $types .= "i";
}

// filtru data start
if (!empty($_GET['date_from'])) {
    $where[] = "l.created_at >= ?";
    $params[] = $_GET['date_from'];
    $types .= "s";
}

// filtru data end
if (!empty($_GET['date_to'])) {
    $where[] = "l.created_at <= ?";
    $params[] = $_GET['date_to'];
    $types .= "s";
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$sql = "
    SELECT l.*, u.name AS user_name
    FROM logs l
    LEFT JOIN users u ON l.user_id = u.id
    $whereSql
    ORDER BY l.id DESC
    LIMIT 300
";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$logs = $stmt->get_result();

// pentru dropdown useri
$users = $conn->query("SELECT id, name FROM users ORDER BY name ASC");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Loguri Sistem</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100 min-h-screen">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-6xl">

    <h1 class="text-3xl font-bold mb-6">Loguri Sistem</h1>

    <!-- FILTRE -->
    <form method="GET" class="bg-white p-4 rounded shadow mb-6 grid grid-cols-1 md:grid-cols-5 gap-4">

        <select name="actiune" class="border p-2 rounded">
            <option value="">Toate acțiunile</option>
            <option value="login_success" <?= ($_GET['actiune'] ?? '') === 'login_success' ? 'selected' : '' ?>>Login succes</option>
            <option value="login_failed" <?= ($_GET['actiune'] ?? '') === 'login_failed' ? 'selected' : '' ?>>Login eșuat</option>
        </select>

        <select name="user_id" class="border p-2 rounded">
            <option value="">Toți utilizatorii</option>
            <?php while ($u = $users->fetch_assoc()): ?>
                <option value="<?= $u['id'] ?>" <?= ($_GET['user_id'] ?? '') == $u['id'] ? 'selected' : '' ?>>
                    <?= $u['name'] ?>
                </option>
            <?php endwhile; ?>
        </select>

        <input type="datetime-local" name="date_from"
               value="<?= $_GET['date_from'] ?? '' ?>"
               class="border p-2 rounded"
               placeholder="De la">

        <input type="datetime-local" name="date_to"
               value="<?= $_GET['date_to'] ?? '' ?>"
               class="border p-2 rounded"
               placeholder="Până la">

        <button class="bg-blue-600 text-white rounded px-4">
            Filtrează
        </button>
    </form>

    <div class="bg-white shadow rounded-lg overflow-hidden">

        <table class="w-full text-sm table-auto">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3">Utilizator</th>
                    <th class="p-3">Acțiune</th>
                    <th class="p-3">Detalii</th>
                    <th class="p-3">IP</th>
                    <th class="p-3">URL</th>
                    <th class="p-3">Data</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200">
                <?php while($l = $logs->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50">
                    <td class="p-3 font-semibold"><?= $l['user_name'] ?? '—' ?></td>
                    <td class="p-3"><?= $l['actiune'] ?></td>
                    <td class="p-3"><?= $l['detalii'] ?></td>
                    <td class="p-3"><?= $l['ip'] ?></td>
                    <td class="p-3"><?= $l['url'] ?></td>
                    <td class="p-3"><?= $l['created_at'] ?></td>
                </tr>
                <?php endwhile; ?>
            </tbody>

        </table>

    </div>

</div>

</body>
</html>
