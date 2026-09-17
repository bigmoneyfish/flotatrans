<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$q = trim($_GET['q'] ?? "");

$where = "1";
if ($q !== "") {
    $safe = $conn->real_escape_string($q);
    $where .= " AND (nume LIKE '%$safe%' OR cnp LIKE '%$safe%' OR telefon LIKE '%$safe%')";
}

$sql = "SELECT *, TIMESTAMPDIFF(MONTH, data_angajare, CURDATE()) AS vechime_luni
        FROM soferi
        WHERE $where
        ORDER BY nume ASC";
$soferi = $conn->query($sql);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Șoferi</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between mb-4">
        <h1 class="text-3xl font-bold">Șoferi</h1>

        <a href="add" class="bg-green-600 text-white px-4 py-2 rounded shadow hover:bg-green-700">
            + Adaugă șofer
        </a>
    </div>

    <form method="GET" class="mb-5">
        <input type="text" name="q" value="<?= htmlspecialchars($q) ?>"
               placeholder="Caută nume, CNP, telefon..."
               class="border p-2 rounded w-full">
    </form>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200">
                <tr>
                    <th class="p-3 text-left">Nume</th>
                    <th class="p-3 text-left">CNP</th>
                    <th class="p-3 text-left">Telefon</th>
                    <th class="p-3 text-left">Vechime</th>
                    <th class="p-3 text-center">Acțiuni</th>
                </tr>
            </thead>

            <tbody class="divide-y">
                <?php while ($s = $soferi->fetch_assoc()): ?>

                    <tr class="hover:bg-gray-50">
                        <td class="p-3 font-semibold"><?= htmlspecialchars($s['nume']) ?></td>
                        <td class="p-3"><?= htmlspecialchars($s['cnp']) ?></td>
                        <td class="p-3"><?= htmlspecialchars($s['telefon']) ?></td>
                        <td class="p-3">
                            <?= floor($s['vechime_luni'] / 12) ?> ani,
                            <?= $s['vechime_luni'] % 12 ?> luni
                        </td>

                        <td class="p-3 text-center whitespace-nowrap">
                            <a href="/flotatrans/Files/index?type=soferi&id=<?= $s['id'] ?>"
   class="text-purple-600 font-bold hover:underline">
    Documente
</a>

                            <a href="edit?id=<?= $s['id'] ?>" class="text-blue-600 hover:underline mr-3">Editează</a>
                            <a href="amenzi?id=<?= $s['id'] ?>" class="text-yellow-600 hover:underline mr-3">Amenzi</a>
                            <a href="daune?id=<?= $s['id'] ?>" class="text-red-600 hover:underline mr-3">Daune</a>

                            <?php if ($_SESSION['user']['role'] === 'admin'): ?>
                                <a href="delete?id=<?= $s['id'] ?>"
                                   onclick="return confirm('Ștergi șoferul?')"
                                   class="text-red-700 hover:underline">Șterge</a>
                            <?php endif; ?>
                        </td>
                    </tr>

                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>
