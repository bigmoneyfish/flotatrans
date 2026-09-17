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
    $data_incetare = $_POST['data_incetare'] ?? '';
    $motiv = trim($_POST['motiv'] ?? '');
    $fisier = null; // upload dacă vrei

    if ($data_incetare === '') $errors[] = "Data încetării este obligatorie.";

    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO angajati_incetari (angajat_id, data_incetare, motiv, fisier)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->bind_param("isss", $angajat_id, $data_incetare, $motiv, $fisier);
        $stmt->execute();
        addLog($conn, 'Încetare contract adăugată', "Angajat: {$angajat['nume']}, Data: $data_incetare, Motiv: $motiv");

        // opțional: actualizezi și în tabelul angajati
        $conn->prepare("UPDATE angajati SET data_incetare = ?, activ = 0 WHERE id = ?")
             ->bind_param("si", $data_incetare, $angajat_id)
             ->execute();

        header("Location: view.php?id=$angajat_id&tab=incetari");
        exit;
    }
}

include "../../layout/header.php";
?>

<h2 class="text-2xl font-bold mb-2">Adaugă încetare contract</h2>
<p class="text-sm mb-4">Angajat: <span class="font-semibold"><?= htmlspecialchars($angajat['nume']) ?></span></p>

<?php if (!empty($errors)): ?>
    <div class="mb-3 bg-red-100 text-red-700 text-xs px-3 py-2 rounded">
        <?= implode("<br>", array_map('htmlspecialchars', $errors)) ?>
    </div>
<?php endif; ?>

<form method="post" class="bg-white border rounded-lg p-4 space-y-4 text-sm max-w-xl">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Data încetării *</label>
            <input type="date" name="data_incetare" class="w-full border rounded px-2 py-1" required>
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
        <a href="view.php?id=<?= $angajat_id ?>&tab=incetari" class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
            Înapoi
        </a>
    </div>
</form>

<?php include "../../layout/footer.php"; ?>
