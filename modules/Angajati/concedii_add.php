<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";
require_once "../../app/logs.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

$angajat_id = (int)($_GET['angajat_id'] ?? 0);
if ($angajat_id <= 0) die("ID angajat invalid.");

$angajat = $conn->query("SELECT nume FROM angajati WHERE id = $angajat_id")->fetch_assoc();
if (!$angajat) die("Angajatul nu există.");

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tip = $_POST['tip'] ?? 'CO';
    $data_start = $_POST['data_start'] ?? '';
    $data_end = $_POST['data_end'] ?? '';
    $motiv = trim($_POST['motiv'] ?? '');
    $fisier = null; // implementi upload dacă vrei

    if ($data_start === '' || $data_end === '') $errors[] = "Perioada este obligatorie.";

    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO angajati_concedii (angajat_id, tip, data_start, data_end, motiv, fisier)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("isssss", $angajat_id, $tip, $data_start, $data_end, $motiv, $fisier);
        $stmt->execute();
        addLog($conn, 'Concediu adăugat', "Angajat: {$angajat['nume']}, Tip: $tip, $data_start - $data_end");
        header("Location: view.php?id=$angajat_id&tab=concedii");
        exit;
    }
}

include "../../layout/header.php";
?>

<h2 class="text-2xl font-bold mb-2">Adaugă concediu</h2>
<p class="text-sm mb-4">Angajat: <span class="font-semibold"><?= htmlspecialchars($angajat['nume']) ?></span></p>

<?php if (!empty($errors)): ?>
    <div class="mb-3 bg-red-100 text-red-700 text-xs px-3 py-2 rounded">
        <?= implode("<br>", array_map('htmlspecialchars', $errors)) ?>
    </div>
<?php endif; ?>

<form method="post" class="bg-white border rounded-lg p-4 space-y-4 text-sm max-w-xl">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Tip concediu</label>
            <select name="tip" class="w-full border rounded px-2 py-1">
                <option value="CO">CO - Concediu de odihnă</option>
                <option value="CFP">CFP - Concediu fără plată</option>
                <option value="Medical">Medical</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Data start *</label>
            <input type="date" name="data_start" class="w-full border rounded px-2 py-1" required>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Data sfârșit *</label>
            <input type="date" name="data_end" class="w-full border rounded px-2 py-1" required>
        </div>
        <div class="md:col-span-2">
            <label class="block text-xs font-semibold mb-1">Motiv</label>
            <textarea name="motiv" rows="3" class="w-full border rounded px-2 py-1"></textarea>
        </div>
    </div>

    <div class="flex gap-2">
        <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded text-sm hover:bg-green-700">
            Salvează
        </button>
        <a href="view.php?id=<?= $angajat_id ?>&tab=concedii" class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
            Înapoi
        </a>
    </div>
</form>

<?php include "../../layout/footer.php"; ?>
