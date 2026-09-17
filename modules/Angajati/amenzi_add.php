<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

$angajat_id = (int)($_GET['angajat_id'] ?? 0);
if ($angajat_id <= 0) {
    die("ID angajat invalid.");
}
$angajat = $conn->query("SELECT nume FROM angajati WHERE id = $angajat_id")->fetch_assoc();
if (!$angajat) {
    die("Angajatul nu există.");
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST['data'] ?? '';
    $tip = trim($_POST['tip'] ?? '');
    $suma = (float)($_POST['suma'] ?? 0);
    $descriere = trim($_POST['descriere'] ?? '');
    $status = $_POST['status'] ?? 'neachitat';

    if ($data === '') $errors[] = "Data este obligatorie.";
    if ($tip === '') $errors[] = "Tipul este obligatoriu.";

    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO angajati_amenzi (angajat_id, data, tip, suma, descriere, status)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("issdss", $angajat_id, $data, $tip, $suma, $descriere, $status);
        $stmt->execute();
        header("Location: view.php?id=$angajat_id&tab=amenzi");
        exit;
    }
}

include "../../layout/header.php";
?>

<h2 class="text-2xl font-bold mb-2">Adaugă amendă</h2>
<p class="text-sm mb-4">Angajat: <span class="font-semibold"><?= htmlspecialchars($angajat['nume']) ?></span></p>

<?php if (!empty($errors)): ?>
    <div class="mb-3 bg-red-100 text-red-700 text-xs px-3 py-2 rounded">
        <?= implode("<br>", array_map('htmlspecialchars', $errors)) ?>
    </div>
<?php endif; ?>

<form method="post" class="bg-white border rounded-lg p-4 space-y-4 text-sm max-w-xl">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Data *</label>
            <input type="date" name="data" class="w-full border rounded px-2 py-1" required>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Tip *</label>
            <input type="text" name="tip" class="w-full border rounded px-2 py-1" required>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Sumă</label>
            <input type="number" step="0.01" name="suma" class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Status</label>
            <select name="status" class="w-full border rounded px-2 py-1">
                <option value="neachitat">Neachitat</option>
                <option value="achitat">Achitat</option>
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="block text-xs font-semibold mb-1">Descriere</label>
            <textarea name="descriere" rows="3" class="w-full border rounded px-2 py-1"></textarea>
        </div>
    </div>

    <div class="flex gap-2">
        <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded text-sm hover:bg-green-700">
            Salvează
        </button>
        <a href="view.php?id=<?= $angajat_id ?>&tab=amenzi" class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
            Înapoi
        </a>
    </div>
</form>

<?php include "../../layout/footer.php"; ?>
