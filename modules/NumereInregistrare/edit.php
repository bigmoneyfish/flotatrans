<?php
require "common.php";

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM numere_inregistrare WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$entry = $stmt->get_result()->fetch_assoc();
if (!$entry) {
    die('Înregistrarea nu există.');
}

$ranges = ni_ranges();
$errors = [];
$an = (int)$entry['an'];
$foaie = $entry['tip_registru'];
$directie = $entry['directie'];
$numar = (int)$entry['numar'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = trim($_POST['data_inregistrarii'] ?? '');
    $descriere = trim($_POST['descriere'] ?? '');
    $catre = trim($_POST['catre'] ?? '');

    if ($data === '') {
        $errors[] = 'Data înregistrării este obligatorie.';
    }
    if ($descriere === '') {
        $errors[] = 'Descrierea este obligatorie.';
    }

    if (!$errors) {
        $stmt = $conn->prepare("UPDATE numere_inregistrare SET data_inregistrarii = ?, descriere = ?, catre = ? WHERE id = ?");
        $stmt->bind_param('sssi', $data, $descriere, $catre, $id);
        $stmt->execute();

        header('Location: ' . ni_url('index.php', ['an' => $an, 'foaie' => $foaie, 'updated' => 1]));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Editează număr de înregistrare</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-2xl bg-white rounded-lg shadow p-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">Editează număr de înregistrare</h1>
        <a href="<?= ni_url('index.php', ['an' => $an, 'foaie' => $foaie]) ?>" class="text-blue-600 hover:underline">Înapoi</a>
    </div>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e): ?>
                <div>• <?= ni_h($e) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-6 bg-gray-50 rounded p-4 text-sm">
        <div>
            <div class="text-xs text-gray-500 uppercase">An</div>
            <div class="font-bold"><?= (int)$an ?></div>
        </div>
        <div>
            <div class="text-xs text-gray-500 uppercase">Foaie</div>
            <div class="font-bold"><?= ni_h(ni_sheet_label($foaie)) ?></div>
        </div>
        <div>
            <div class="text-xs text-gray-500 uppercase">Tip</div>
            <div class="font-bold"><?= ni_h(ni_direction_label($directie)) ?></div>
        </div>
        <div>
            <div class="text-xs text-gray-500 uppercase">Nr.</div>
            <div class="font-bold"><?= (int)$numar ?></div>
        </div>
    </div>

    <form method="POST" class="space-y-4">
        <div>
            <label class="block font-semibold mb-1">Data înregistrării</label>
            <input type="date" name="data_inregistrarii" value="<?= ni_h($_POST['data_inregistrarii'] ?? $entry['data_inregistrarii']) ?>" class="w-full border rounded p-2" required>
        </div>

        <div>
            <label class="block font-semibold mb-1">Descriere</label>
            <textarea name="descriere" rows="4" class="w-full border rounded p-2" required><?= ni_h($_POST['descriere'] ?? $entry['descriere']) ?></textarea>
        </div>

        <div>
            <label class="block font-semibold mb-1">Către</label>
            <input type="text" name="catre" value="<?= ni_h($_POST['catre'] ?? $entry['catre']) ?>" class="w-full border rounded p-2">
        </div>

        <div class="flex gap-2 pt-2">
            <button class="bg-blue-600 text-white px-5 py-2 rounded hover:bg-blue-700">Salvează modificările</button>
            <a href="<?= ni_url('index.php', ['an' => $an, 'foaie' => $foaie]) ?>" class="px-5 py-2 rounded bg-gray-200 hover:bg-gray-300">Renunță</a>
        </div>
    </form>
</div>
</body>
</html>
