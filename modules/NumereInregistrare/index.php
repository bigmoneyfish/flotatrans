<?php
require "common.php";

$an = ni_selected_year($conn);
ni_insert_year_if_missing($conn, $an);
$years = ni_get_years($conn);
$foaie = $_GET['foaie'] ?? 'personal';
$ranges = ni_ranges();
if (!isset($ranges[$foaie])) {
    $foaie = 'personal';
}

$stmt = $conn->prepare("SELECT * FROM numere_inregistrare WHERE an = ? AND tip_registru = ? ORDER BY directie ASC, numar ASC");
$stmt->bind_param('is', $an, $foaie);
$stmt->execute();
$res = $stmt->get_result();
$entries = [];
while ($row = $res->fetch_assoc()) {
    $entries[$row['directie'] . '_' . (int)$row['numar']] = $row;
}
$maxYear = $years ? max($years) : 2026;
$nextYear = $maxYear + 1;

function render_ni_table($directie, $config, $entries, $an, $foaie) {
    ?>
    <div class="bg-white rounded-lg shadow overflow-hidden">
        <div class="px-4 py-3 border-b bg-gray-50 flex items-center justify-between">
            <div>
                <h2 class="font-bold text-lg"><?= ni_h($config['title']) ?></h2>
                <p class="text-xs text-gray-500">Plajă: <?= (int)$config['start'] ?> - <?= (int)$config['end'] ?></p>
            </div>
            <a href="<?= ni_url('add.php', ['an' => $an, 'foaie' => $foaie, 'directie' => $directie]) ?>"
               class="text-sm bg-blue-600 text-white px-3 py-2 rounded hover:bg-blue-700">
                + Adaugă
            </a>
        </div>
        <div class="overflow-x-auto max-h-[74vh]">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-200 text-gray-700 uppercase text-xs sticky top-0 z-10">
                    <tr>
                        <th class="p-2 border text-right w-24">Nr. de înregistrare</th>
                        <th class="p-2 border text-left w-32">Data înregistrării</th>
                        <th class="p-2 border text-left min-w-72">Descriere</th>
                        <th class="p-2 border text-left w-44">Către</th>
                        <th class="p-2 border text-center w-28">Acțiuni</th>
                    </tr>
                </thead>
                <tbody>
                    <?php for ($nr = (int)$config['start']; $nr <= (int)$config['end']; $nr++): ?>
                        <?php
                        $key = $directie . '_' . $nr;
                        $row = $entries[$key] ?? null;
                        ?>
                        <tr class="border-t hover:bg-gray-50 <?= $row ? '' : 'text-gray-400' ?>">
                            <td class="p-2 border text-right font-semibold text-gray-900"><?= $nr ?></td>
                            <td class="p-2 border whitespace-nowrap"><?= $row ? ni_h(ni_format_date($row['data_inregistrarii'])) : '' ?></td>
                            <td class="p-2 border text-gray-900"><?= $row ? nl2br(ni_h($row['descriere'])) : '' ?></td>
                            <td class="p-2 border text-gray-900"><?= $row ? ni_h($row['catre']) : '' ?></td>
                            <td class="p-2 border text-center whitespace-nowrap">
                                <?php if ($row): ?>
                                    <a class="text-blue-600 hover:underline" href="<?= ni_url('edit.php', ['id' => (int)$row['id']]) ?>">Editează</a>
                                    <span class="text-gray-300">·</span>
                                    <a class="text-red-600 hover:underline" href="<?= ni_url('delete.php', ['id' => (int)$row['id']]) ?>" onclick="return confirm('Ștergi această înregistrare?');">Șterge</a>
                                <?php else: ?>
                                    <a class="text-green-600 hover:underline" href="<?= ni_url('add.php', ['an' => $an, 'foaie' => $foaie, 'directie' => $directie, 'numar' => $nr]) ?>">Adaugă</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Numere de înregistrare</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 px-4 max-w-[1600px]">
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 mb-6">
        <div>
            <h1 class="text-3xl font-bold">Numere de înregistrare</h1>
            <p class="text-sm text-gray-600 mt-1">Registru pe ani, cu aceleași plaje ca în fișierul Excel.</p>
        </div>
        <div class="flex flex-col sm:flex-row gap-2">
            <form method="POST" action="<?= ni_url('new_year.php') ?>" onsubmit="return confirm('Creezi anul <?= (int)$nextYear ?>?');">
                <input type="hidden" name="an_nou" value="<?= (int)$nextYear ?>">
                <button class="w-full sm:w-auto bg-purple-600 text-white px-4 py-2 rounded-lg shadow hover:bg-purple-700">
                    + An nou <?= (int)$nextYear ?>
                </button>
            </form>
            <a href="<?= ni_url('add.php', ['an' => $an, 'foaie' => $foaie]) ?>"
               class="w-full sm:w-auto text-center bg-green-600 text-white px-4 py-2 rounded-lg shadow hover:bg-green-700">
                + Adaugă intrare
            </a>
        </div>
    </div>

    <?php if (isset($_GET['added'])): ?>
        <div class="bg-green-100 text-green-800 p-3 rounded mb-4">Înregistrarea a fost adăugată.</div>
    <?php endif; ?>
    <?php if (isset($_GET['updated'])): ?>
        <div class="bg-blue-100 text-blue-800 p-3 rounded mb-4">Înregistrarea a fost actualizată.</div>
    <?php endif; ?>
    <?php if (isset($_GET['deleted'])): ?>
        <div class="bg-red-100 text-red-800 p-3 rounded mb-4">Înregistrarea a fost ștearsă.</div>
    <?php endif; ?>
    <?php if (isset($_GET['year_created'])): ?>
        <div class="bg-purple-100 text-purple-800 p-3 rounded mb-4">Anul nou a fost creat.</div>
    <?php endif; ?>

    <div class="bg-white rounded-lg shadow p-4 mb-5">
        <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4">
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">An</label>
                    <select name="an" class="border rounded px-3 py-2 min-w-32" onchange="this.form.submit()">
                        <?php foreach ($years as $y): ?>
                            <option value="<?= (int)$y ?>" <?= $y == $an ? 'selected' : '' ?>><?= (int)$y ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <input type="hidden" name="foaie" value="<?= ni_h($foaie) ?>">
                <noscript><button class="bg-blue-600 text-white px-4 py-2 rounded">Caută</button></noscript>
            </form>
            <div class="flex gap-2">
                <?php foreach ($ranges as $key => $cfg): ?>
                    <a href="<?= ni_url('index.php', ['an' => $an, 'foaie' => $key]) ?>"
                       class="px-4 py-2 rounded-lg text-sm font-semibold <?= $foaie === $key ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' ?>">
                        <?= ni_h($cfg['label']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="mb-4 flex items-center justify-between">
        <h2 class="text-xl font-bold">Foaia <?= ni_h($ranges[$foaie]['label']) ?> · <?= (int)$an ?></h2>
        <span class="text-xs text-gray-500">Afișare identică pe plaje: intrare + ieșire</span>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 items-start">
        <?php render_ni_table('intrare', $ranges[$foaie]['intrare'], $entries, $an, $foaie); ?>
        <?php render_ni_table('iesire', $ranges[$foaie]['iesire'], $entries, $an, $foaie); ?>
    </div>
</div>
</body>
</html>
