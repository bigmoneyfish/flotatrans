<?php
require "common.php";

$ranges = ni_ranges();
$years = ni_get_years($conn);
$an = isset($_GET['an']) ? (int)$_GET['an'] : ni_default_year($conn);
$foaie = $_GET['foaie'] ?? 'personal';
$directie = $_GET['directie'] ?? 'intrare';
$numar = isset($_GET['numar']) ? (int)$_GET['numar'] : '';
$errors = [];

if (!isset($ranges[$foaie])) {
    $foaie = 'personal';
}
if (!in_array($directie, ['intrare', 'iesire'], true)) {
    $directie = 'intrare';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $an = (int)($_POST['an'] ?? 0);
    $foaie = $_POST['tip_registru'] ?? '';
    $directie = $_POST['directie'] ?? '';
    $numar = (int)($_POST['numar'] ?? 0);
    $data = trim($_POST['data_inregistrarii'] ?? '');
    $descriere = trim($_POST['descriere'] ?? '');
    $catre = trim($_POST['catre'] ?? '');

    if ($an < 2000 || $an > 2100) {
        $errors[] = 'Anul este invalid.';
    }
    if (!isset($ranges[$foaie])) {
        $errors[] = 'Foaia selectată este invalidă.';
    }
    if (!in_array($directie, ['intrare', 'iesire'], true)) {
        $errors[] = 'Tipul de număr este invalid.';
    }
    if (!$numar || !ni_valid_number($foaie, $directie, $numar)) {
        $range = ni_range_for($foaie, $directie);
        if ($range) {
            $errors[] = 'Numărul trebuie să fie în plaja ' . $range['start'] . ' - ' . $range['end'] . '.';
        } else {
            $errors[] = 'Numărul este invalid.';
        }
    }
    if ($data === '') {
        $errors[] = 'Data înregistrării este obligatorie.';
    }
    if ($descriere === '') {
        $errors[] = 'Descrierea este obligatorie.';
    }

    if (!$errors) {
        ni_insert_year_if_missing($conn, $an);

        $check = $conn->prepare("SELECT id FROM numere_inregistrare WHERE an = ? AND tip_registru = ? AND directie = ? AND numar = ? LIMIT 1");
        $check->bind_param('issi', $an, $foaie, $directie, $numar);
        $check->execute();
        if ($check->get_result()->fetch_assoc()) {
            $errors[] = 'Numărul selectat este deja folosit pentru anul acesta.';
        }
    }

    if (!$errors) {
        $uid = (int)($_SESSION['user']['id'] ?? 0);
        $stmt = $conn->prepare("INSERT INTO numere_inregistrare (an, tip_registru, directie, numar, data_inregistrarii, descriere, catre, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('ississsi', $an, $foaie, $directie, $numar, $data, $descriere, $catre, $uid);
        $stmt->execute();

        header('Location: ' . ni_url('index.php', ['an' => $an, 'foaie' => $foaie, 'added' => 1]));
        exit;
    }
}

$currentRange = ni_range_for($foaie, $directie);
if ($numar === '' && $currentRange) {
    $numar = $currentRange['start'];
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Adaugă număr de înregistrare</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-2xl bg-white rounded-lg shadow p-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">Adaugă număr de înregistrare</h1>
        <a href="<?= ni_url('index.php', ['an' => $an, 'foaie' => $foaie]) ?>" class="text-blue-600 hover:underline">Înapoi</a>
    </div>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e): ?>
                <div>• <?= ni_h($e) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block font-semibold mb-1">An</label>
                <select name="an" class="w-full border rounded p-2" required>
                    <?php foreach ($years as $y): ?>
                        <option value="<?= (int)$y ?>" <?= $y == $an ? 'selected' : '' ?>><?= (int)$y ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">Foaie</label>
                <select name="tip_registru" id="tip_registru" class="w-full border rounded p-2" required>
                    <?php foreach ($ranges as $key => $cfg): ?>
                        <option value="<?= ni_h($key) ?>" <?= $key === $foaie ? 'selected' : '' ?>><?= ni_h($cfg['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">Tip număr</label>
                <select name="directie" id="directie" class="w-full border rounded p-2" required>
                    <option value="intrare" <?= $directie === 'intrare' ? 'selected' : '' ?>>Intrare</option>
                    <option value="iesire" <?= $directie === 'iesire' ? 'selected' : '' ?>>Ieșire</option>
                </select>
            </div>
        </div>

        <div>
            <label class="block font-semibold mb-1">Nr. de înregistrare</label>
            <input type="number" name="numar" id="numar" value="<?= ni_h($numar) ?>" min="<?= (int)$currentRange['start'] ?>" max="<?= (int)$currentRange['end'] ?>" class="w-full border rounded p-2" required>
            <p id="rangeHelp" class="text-xs text-gray-500 mt-1">Plajă disponibilă: <?= (int)$currentRange['start'] ?> - <?= (int)$currentRange['end'] ?></p>
        </div>

        <div>
            <label class="block font-semibold mb-1">Data înregistrării</label>
            <input type="date" name="data_inregistrarii" value="<?= ni_h($_POST['data_inregistrarii'] ?? date('Y-m-d')) ?>" class="w-full border rounded p-2" required>
        </div>

        <div>
            <label class="block font-semibold mb-1">Descriere</label>
            <textarea name="descriere" rows="4" class="w-full border rounded p-2" required><?= ni_h($_POST['descriere'] ?? '') ?></textarea>
        </div>

        <div>
            <label class="block font-semibold mb-1">Către</label>
            <input type="text" name="catre" value="<?= ni_h($_POST['catre'] ?? '') ?>" class="w-full border rounded p-2">
        </div>

        <div class="flex gap-2 pt-2">
            <button class="bg-blue-600 text-white px-5 py-2 rounded hover:bg-blue-700">Salvează</button>
            <a href="<?= ni_url('index.php', ['an' => $an, 'foaie' => $foaie]) ?>" class="px-5 py-2 rounded bg-gray-200 hover:bg-gray-300">Renunță</a>
        </div>
    </form>
</div>

<script>
const ranges = {
    personal: { intrare: [1, 200], iesire: [201, 500] },
    normal: { intrare: [501, 700], iesire: [701, 900] }
};
const foaie = document.getElementById('tip_registru');
const directie = document.getElementById('directie');
const numar = document.getElementById('numar');
const help = document.getElementById('rangeHelp');
function updateRange(resetValue) {
    const r = ranges[foaie.value][directie.value];
    numar.min = r[0];
    numar.max = r[1];
    help.textContent = 'Plajă disponibilă: ' + r[0] + ' - ' + r[1];
    const val = parseInt(numar.value || '0', 10);
    if (resetValue || val < r[0] || val > r[1]) {
        numar.value = r[0];
    }
}
foaie.addEventListener('change', function(){ updateRange(true); });
directie.addEventListener('change', function(){ updateRange(true); });
updateRange(false);
</script>
</body>
</html>
