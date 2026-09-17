<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireRole("admin");

$id = (int)($_GET['id'] ?? 0);

// Preluăm documentul
$stmt = $conn->prepare("
    SELECT * FROM birocratie_documente WHERE id=? LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();

if (!$doc) {
    die("Documentul nu există.");
}

// Categorii
$cats = $conn->query("SELECT * FROM birocratie_categorii ORDER BY nume ASC");

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nume = trim($_POST['nume'] ?? '');
    $descriere = trim($_POST['descriere'] ?? '');
    $categorie_id = (int)($_POST['categorie_id'] ?? 0);
    $doar_admin = isset($_POST['doar_admin']) ? 1 : 0;
    $fisier_nou = null;

    if (!$nume)         $errors[] = "Denumirea documentului este obligatorie.";
    if (!$categorie_id) $errors[] = "Selectează o categorie.";

    // Dacă s-a încărcat fișier nou
    if (isset($_FILES['fisier']) && $_FILES['fisier']['error'] === UPLOAD_ERR_OK) {

        $uploadDir = __DIR__ . "/../../uploads/birocratie/";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $orig = basename($_FILES['fisier']['name']);
        $safe = time() . "_" . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $orig);
        $finalPath = $uploadDir . $safe;

        if (move_uploaded_file($_FILES['fisier']['tmp_name'], $finalPath)) {
            $fisier_nou = "/flotatrans/uploads/birocratie/" . $safe;

            // Ștergem vechiul fișier
            $oldPath = $_SERVER['DOCUMENT_ROOT'] . $doc['fisier'];
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }
    }

    if (empty($errors)) {

        if ($fisier_nou) {
            $stmt = $conn->prepare("
                UPDATE birocratie_documente
                SET nume=?, descriere=?, categorie_id=?, doar_admin=?, fisier=?
                WHERE id=?
            ");
            $stmt->bind_param("ssissi",
                $nume, $descriere, $categorie_id, $doar_admin, $fisier_nou, $id
            );
        } else {
            $stmt = $conn->prepare("
                UPDATE birocratie_documente
                SET nume=?, descriere=?, categorie_id=?, doar_admin=?
                WHERE id=?
            ");
            $stmt->bind_param("sssii",
                $nume, $descriere, $categorie_id, $doar_admin, $id
            );
        }

        $stmt->execute();

        addLog($conn, "Document birocratie editat", "ID: $id, nume: $nume");

        header("Location: /flotatrans/Birocratie/index?updated=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Editează document</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Editează document</h1>

<?php if ($errors): ?>
    <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
        <?php foreach ($errors as $e) echo "• $e<br>"; ?>
    </div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data">

    <label class="font-semibold">Denumire document</label>
    <input type="text" name="nume" value="<?= htmlspecialchars($doc['nume']) ?>"
           class="w-full p-2 border rounded mb-4">

    <label class="font-semibold">Categorie</label>
    <select name="categorie_id" class="w-full p-2 border rounded mb-4">
        <?php while ($c = $cats->fetch_assoc()): ?>
            <option value="<?= $c['id'] ?>"
                <?= ($doc['categorie_id'] == $c['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($c['nume']) ?>
            </option>
        <?php endwhile; ?>
    </select>

    <label class="font-semibold">Descriere (opțional)</label>
    <textarea name="descriere" class="w-full p-2 border rounded mb-4"
              rows="3"><?= htmlspecialchars($doc['descriere']) ?></textarea>

    <label class="font-semibold">Fișier actual:</label>
    <p class="mb-4">
        <a href="<?= $doc['fisier'] ?>" target="_blank" class="text-blue-600 underline">
            <?= basename($doc['fisier']) ?>
        </a>
    </p>

    <label class="font-semibold">Înlocuiește fișierul</label>
    <input type="file" name="fisier" class="w-full mb-4">

    <label class="inline-flex items-center mb-4">
        <input type="checkbox" name="doar_admin"
               <?= $doc['doar_admin'] ? 'checked' : '' ?> class="mr-2">
        Vizibil doar admin
    </label>

    <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Salvează modificările
    </button>

    <a href="/flotatrans/Birocratie/index"
       class="ml-2 text-gray-600 hover:underline">Renunță</a>

</form>

</div>

</body>
</html>
