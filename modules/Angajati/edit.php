<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    die("ID invalid.");
}

$angajat = $conn->query("SELECT * FROM angajati WHERE id = $id")->fetch_assoc();
if (!$angajat) {
    die("Angajatul nu există.");
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nume = trim($_POST['nume'] ?? '');
    $functie = trim($_POST['functie'] ?? '');
    $cnp = trim($_POST['cnp'] ?? '');
    $telefon = trim($_POST['telefon'] ?? '');
    $adresa = trim($_POST['adresa'] ?? '');
    $data_angajarii = $_POST['data_angajarii'] ?? '';
    $data_incetare = $_POST['data_incetare'] ?? null;
    if ($data_incetare === '') $data_incetare = null;
    $activ = isset($_POST['activ']) ? 1 : 0;

    if ($nume === '') $errors[] = "Numele este obligatoriu.";
    if ($functie === '') $errors[] = "Funcția este obligatorie.";
    if ($data_angajarii === '') $errors[] = "Data angajării este obligatorie.";

    if (empty($errors)) {
        $stmt = $conn->prepare("
            UPDATE angajati
            SET nume = ?, functie = ?, cnp = ?, telefon = ?, adresa = ?, data_angajarii = ?, data_incetare = ?, activ = ?
            WHERE id = ?
        ");
        $stmt->bind_param(
            "sssssssii",
            $nume,
            $functie,
            $cnp,
            $telefon,
            $adresa,
            $data_angajarii,
            $data_incetare,
            $activ,
            $id
        );
        $stmt->execute();
        header("Location: view.php?id=" . $id);
        exit;
    }
}

include "../../layout/header.php";
?>

<h2 class="text-2xl font-bold mb-4">Editează angajat</h2>

<?php if (!empty($errors)): ?>
    <div class="mb-3 bg-red-100 text-red-700 text-xs px-3 py-2 rounded">
        <?= implode("<br>", array_map('htmlspecialchars', $errors)) ?>
    </div>
<?php endif; ?>

<form method="post" class="bg-white border rounded-lg p-4 space-y-4 text-sm max-w-xl">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Nume *</label>
            <input type="text" name="nume" class="w-full border rounded px-2 py-1"
                   value="<?= htmlspecialchars($angajat['nume']) ?>" required>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Funcție *</label>
            <input type="text" name="functie" class="w-full border rounded px-2 py-1"
                   value="<?= htmlspecialchars($angajat['functie']) ?>" required>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">CNP</label>
            <input type="text" name="cnp" maxlength="13" class="w-full border rounded px-2 py-1"
                   value="<?= htmlspecialchars($angajat['cnp']) ?>">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Telefon</label>
            <input type="text" name="telefon" class="w-full border rounded px-2 py-1"
                   value="<?= htmlspecialchars($angajat['telefon']) ?>">
        </div>
        <div class="md:col-span-2">
            <label class="block text-xs font-semibold mb-1">Adresă</label>
            <input type="text" name="adresa" class="w-full border rounded px-2 py-1"
                   value="<?= htmlspecialchars($angajat['adresa']) ?>">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Data angajării *</label>
            <input type="date" name="data_angajarii" class="w-full border rounded px-2 py-1"
                   value="<?= htmlspecialchars($angajat['data_angajarii']) ?>" required>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Data încetării</label>
            <input type="date" name="data_incetare" class="w-full border rounded px-2 py-1"
                   value="<?= htmlspecialchars($angajat['data_incetare']) ?>">
        </div>
        <div class="flex items-center gap-2 mt-2">
            <input type="checkbox" name="activ" id="activ"
                   <?= $angajat['activ'] ? 'checked' : '' ?>>
            <label for="activ" class="text-xs font-semibold">Activ</label>
        </div>
    </div>

    <div class="flex gap-2">
        <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded text-sm hover:bg-green-700">
            Salvează
        </button>
        <a href="view.php?id=<?= $angajat['id'] ?>" class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
            Înapoi
        </a>
    </div>
</form>

<?php include "../../layout/footer.php"; ?>
