<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();
require_once __DIR__ . "/_angajati_status.php";

$sql = "
    SELECT c.*, u.name AS user_name, DATEDIFF(c.urmatoare_desc, CURDATE()) AS zile
    FROM carduri_tahograf c
    LEFT JOIN users u ON c.introdus_de = u.id
    ORDER BY c.urmatoare_desc ASC, c.nume_sofer ASC
";
$result = $conn->query($sql);

$angajatiIndex = tahograf_build_angajati_index($conn);
$carduriRows = [];
while ($result && ($row = $result->fetch_assoc())) {
    $status = tahograf_get_angajat_status_for_card((string)$row['nume_sofer'], $angajatiIndex);
    $row['activ_angajat'] = $status['matched'] ? (int)$status['activ'] : 1;
    $carduriRows[] = $row;
}
tahograf_sort_cards_with_inactive_last($carduriRows);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Carduri Tahograf</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between mb-6 items-center">
        <h1 class="text-3xl font-bold">Carduri Tahograf Șoferi</h1>

        <a href="/flotatrans/Tahograf/add_card"
           class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 shadow">
           + Adaugă card
        </a>
    </div>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 uppercase text-xs text-gray-700">
                <tr>
                    <th class="p-3 text-left">Șofer</th>
                    <th class="p-3 text-left">Ultima descărcare</th>
                    <th class="p-3 text-left">Următoarea descărcare</th>
                    <th class="p-3 text-left">Zile rămase</th>
                    <th class="p-3 text-left">Observații</th>
                    <th class="p-3 text-center">Acțiuni</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
            <?php foreach ($carduriRows as $c): ?>
                <?php
                $zile = isset($c['zile']) ? (int)$c['zile'] : (int)ceil((strtotime($c['urmatoare_desc']) - time()) / 86400);
                $dezactivat = ((int)($c['activ_angajat'] ?? 1) === 0);
                if ($dezactivat) {
                    $color = "bg-gray-100 text-gray-500";
                    $status = "Dezactivat";
                    $icon = "⛔";
                } elseif ($zile <= 1) {
                    $color = "bg-red-300";
                    $status = "Critic";
                    $icon = "⚠️";
                } elseif ($zile <= 7) {
                    $color = "bg-red-100";
                    $status = "Urgent";
                    $icon = "⏰";
                } elseif ($zile <= 15) {
                    $color = "bg-yellow-100";
                    $status = "Curând";
                    $icon = "⌛";
                } elseif ($zile <= 28) {
                    $color = "bg-yellow-50";
                    $status = "În termen";
                    $icon = "✅";
                } else {
                    $color = "";
                    $status = "OK";
                    $icon = "✅";
                }
                $soferLabel = $c['nume_sofer'] . ($dezactivat ? ' (dezactivat)' : '');
                $observatii = trim((string)($c['observatii'] ?? ''));
                if ($dezactivat) {
                    $observatii = trim($observatii . ($observatii !== '' ? "\n" : '') . '(dezactivat)');
                }
                ?>
                <tr class="hover:bg-gray-50 <?= $color ?>">
                    <td class="p-3 font-semibold"><?= htmlspecialchars($soferLabel) ?></td>
                    <td class="p-3"><?= $c['data_ultima_desc'] ?></td>
                    <td class="p-3"><?= $c['urmatoare_desc'] ?></td>
                    <td class="p-3">
                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs <?= $dezactivat ? 'bg-gray-200 text-gray-700' : 'bg-white/60' ?>">
                            <?= $icon ?> <?= $zile ?> zile<?= $status !== '' ? ' (' . htmlspecialchars($status) . ')' : '' ?>
                        </span>
                    </td>
                    <td class="p-3"><?= nl2br(htmlspecialchars($observatii)) ?></td>
                    <td class="p-3 text-center whitespace-nowrap">
                        <a href="/flotatrans/Tahograf/edit_card?id=<?= $c['id'] ?>"
                           class="text-blue-600 hover:underline mr-2">Editează</a>
                        <a href="/flotatrans/Tahograf/delete_card?id=<?= $c['id'] ?>"
                           onclick="return confirm('Ștergi acest card?');"
                           class="text-red-600 hover:underline">Șterge</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</div>
</body>
</html>
