<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$role        = $_SESSION['user']['role'] ?? '';
$isAdmin     = ($role === 'admin');
$isSecretara = ($role === 'secretara');

if (!$isAdmin && !$isSecretara) {
    die("Acces interzis.");
}

// Filtre
$data_s  = $_GET['data_s']  ?? '';
$data_e  = $_GET['data_e']  ?? '';
$factura = $_GET['factura'] ?? '';

$where = [];
if ($data_s !== '')  $where[] = "s.data_intrare >= '" . $conn->real_escape_string($data_s) . "'";
if ($data_e !== '')  $where[] = "s.data_intrare <= '" . $conn->real_escape_string($data_e) . "'";
if ($factura !== '') $where[] = "s.numar_factura LIKE '%" . $conn->real_escape_string($factura) . "%'";
$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$rows = $conn->query("
    SELECT s.*, u.name AS introdus_de
    FROM adblue_stoc s
    LEFT JOIN users u ON u.id = s.introdus_de
    $whereSql
    ORDER BY s.data_intrare DESC, s.id DESC
");

$added     = $_GET['added']   ?? null;
$updated   = $_GET['updated'] ?? null;
$deleted   = $_GET['deleted'] ?? null;
$error     = $_GET['error']   ?? null;
$importMsg = isset($_GET['import_msg']) ? urldecode($_GET['import_msg']) : null;
?>
<!DOCTYPE html>
<html>
<head>
<title>Stoc AdBlue</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">📦 Stoc AdBlue</h1>
        <div class="flex gap-2">
            <a href="/flotatrans/Adblue/import_pdf"
               class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700">
                📄 Import factură PDF
            </a>
            <a href="/flotatrans/Adblue/add_stoc"
               class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                + Adaugă în stoc
            </a>
        </div>
    </div>

    <?php if ($importMsg): ?>
        <div class="bg-indigo-100 text-indigo-800 p-3 rounded mb-4"><?= htmlspecialchars($importMsg) ?></div>
    <?php endif; ?>

    <?php if ($added): ?>
        <div class="bg-green-100 text-green-800 p-3 rounded mb-4">Intrarea în stoc a fost adăugată.</div>
    <?php endif; ?>
    <?php if ($updated): ?>
        <div class="bg-blue-100 text-blue-800 p-3 rounded mb-4">Intrarea în stoc a fost actualizată.</div>
    <?php endif; ?>
    <?php if ($deleted): ?>
        <div class="bg-red-100 text-red-800 p-3 rounded mb-4">Intrarea a fost ștearsă.</div>
    <?php endif; ?>
    <?php if ($error === 'stoc_negativ'): ?>
        <div class="bg-amber-100 text-amber-800 p-3 rounded mb-4">
            Nu pot șterge intrarea: ar rezulta stoc AdBlue negativ. Șterge întâi alimentările din stoc / consumul asociat sau corectează valorile.
        </div>
    <?php endif; ?>

    <!-- Filtre -->
    <form method="get" class="bg-white border rounded-lg px-4 py-3 mb-4 flex flex-wrap items-end gap-3 text-sm">
        <div>
            <label class="block text-xs font-semibold mb-1 text-gray-600">De la</label>
            <input type="date" name="data_s" value="<?= htmlspecialchars($data_s) ?>"
                   class="border rounded px-2 py-1.5 text-sm">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1 text-gray-600">Până la</label>
            <input type="date" name="data_e" value="<?= htmlspecialchars($data_e) ?>"
                   class="border rounded px-2 py-1.5 text-sm">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1 text-gray-600">Număr factură</label>
            <input type="text" name="factura" value="<?= htmlspecialchars($factura) ?>"
                   placeholder="caută..." class="border rounded px-2 py-1.5 text-sm w-40">
        </div>
        <div class="flex gap-2 items-end">
            <button type="submit" class="px-4 py-1.5 bg-blue-600 text-white rounded text-sm hover:bg-blue-700">Filtrează</button>
            <a href="/flotatrans/Adblue/stoc_list" class="px-3 py-1.5 bg-gray-200 rounded text-sm hover:bg-gray-300">Reset</a>
        </div>
        <?php if ($where): ?>
        <span class="text-xs text-blue-600 font-semibold self-end">
            <?= $rows->num_rows ?> rezultat<?= $rows->num_rows != 1 ? 'e' : '' ?>
        </span>
        <?php endif; ?>
    </form>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm text-center">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3">Data</th>
                    <th class="p-3">Cantitate</th>
                    <th class="p-3">Preț/L</th>
                    <th class="p-3">Total fără TVA</th>
                    <th class="p-3">TVA</th>
                    <th class="p-3">Total cu TVA</th>
                    <th class="p-3">Factură</th>
                    <th class="p-3">Introdus de</th>
                    <th class="p-3">Acțiuni</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
            <?php if ($rows->num_rows === 0): ?>
                <tr>
                    <td colspan="9" class="p-4 text-center text-gray-500">Nicio înregistrare pentru filtrele selectate.</td>
                </tr>
            <?php else: ?>
            <?php while ($r = $rows->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50">
                    <td class="p-3"><?= htmlspecialchars($r['data_intrare']) ?></td>
                    <td class="p-3 font-semibold"><?= number_format($r['cantitate'], 2) ?> L</td>
                    <td class="p-3"><?= $r['pret_litru'] > 0 ? number_format($r['pret_litru'], 4) . ' lei' : '-' ?></td>
                    <td class="p-3 font-semibold text-blue-700">
                        <?= $r['pret_litru'] > 0 ? number_format($r['cantitate'] * $r['pret_litru'], 2) . ' lei' : '-' ?>
                    </td>
                    <td class="p-3 text-orange-600">
                        <?= !empty($r['are_tva']) ? number_format($r['tva_valoare'], 2) . ' lei' : '-' ?>
                    </td>
                    <td class="p-3 font-bold text-green-700">
                        <?= !empty($r['are_tva']) ? number_format($r['total_cu_tva'], 2) . ' lei' : '-' ?>
                    </td>
                    <td class="p-3"><?= htmlspecialchars($r['numar_factura'] ?: '-') ?></td>
                    <td class="p-3"><?= htmlspecialchars($r['introdus_de'] ?: '-') ?></td>
                    <td class="p-3 flex justify-center gap-3">
                        <a href="/flotatrans/Adblue/edit_stoc?id=<?= $r['id'] ?>"
                           class="text-blue-600 hover:underline">Editează</a>
                        <?php if ($isAdmin): ?>
                        <a href="/flotatrans/Adblue/delete_stoc?id=<?= $r['id'] ?>"
                           onclick="return confirm('Ștergi această intrare din stoc?')"
                           class="text-red-600 hover:underline">Șterge</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>
