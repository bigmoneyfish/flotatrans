<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$isAdmin = ($_SESSION['user']['role'] === 'admin');

// categorii existente
$cats = $conn->query("SELECT * FROM birocratie_categorii ORDER BY nume ASC");

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nume = trim($_POST['nume'] ?? '');
    $descriere = trim($_POST['descriere'] ?? '');
    $categorie_id = (int)($_POST['categorie_id'] ?? 0);
    // Non-adminii NU pot marca documente ca "doar admin" (chiar dacă trimit manual câmpul în POST)
    $doar_admin = ($isAdmin && isset($_POST['doar_admin'])) ? 1 : 0;

    if (!$nume)         $errors[] = "Denumirea documentului este obligatorie.";
    if (!$categorie_id) $errors[] = "Selectează o categorie.";
    if (!isset($_FILES['fisier']) || $_FILES['fisier']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "Este necesar un fișier.";
    }

    if (empty($errors)) {

        $uploadDir = __DIR__ . "/../../uploads/birocratie/";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $origName = basename($_FILES['fisier']['name']);
        $ext = pathinfo($origName, PATHINFO_EXTENSION);
        $safeName = time() . "_" . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $origName);
        $destPath = $uploadDir . $safeName;

        if (!move_uploaded_file($_FILES['fisier']['tmp_name'], $destPath)) {
            $errors[] = "Nu am putut salva fișierul pe server.";
        } else {
            $relativePath = "/flotatrans/uploads/birocratie/" . $safeName;

            $stmt = $conn->prepare("
                INSERT INTO birocratie_documente
                (categorie_id, nume, descriere, fisier, doar_admin, incarcat_de)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $uid = (int)$_SESSION['user']['id'];
            $stmt->bind_param(
                "isssii",
                $categorie_id,
                $nume,
                $descriere,
                $relativePath,
                $doar_admin,
                $uid
            );
            $stmt->execute();

            if (function_exists('addLog')) {
                addLog($conn, "Document birocratie încărcat", "Nume: $nume, cat: $categorie_id");
            }

            header("Location: /flotatrans/Birocratie/index?uploaded=1");
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Încarcă document</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Încarcă document</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <label class="block mb-2 font-semibold">Denumire document</label>
        <input type="text" name="nume"
               value="<?= htmlspecialchars($_POST['nume'] ?? '') ?>"
               class="w-full p-2 border rounded mb-4">

        <label class="block mb-2 font-semibold">Categorie</label>
        <select name="categorie_id" class="w-full p-2 border rounded mb-4">
            <option value="">-- alege --</option>
            <?php while ($c = $cats->fetch_assoc()): ?>
                <option value="<?= $c['id'] ?>"
                    <?= (($_POST['categorie_id'] ?? 0) == $c['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['nume']) ?>
                </option>
            <?php endwhile; ?>
        </select>

        <label class="block mb-2 font-semibold">Descriere (opțional)</label>
        <textarea name="descriere"
                  class="w-full p-2 border rounded mb-4"
                  rows="3"><?= htmlspecialchars($_POST['descriere'] ?? '') ?></textarea>

        <label class="block mb-2 font-semibold">Fișier</label>
        <input type="file" name="fisier" class="w-full mb-4">

        <?php if ($isAdmin): ?>
        <label class="inline-flex items-center mb-4">
            <input type="checkbox" name="doar_admin" class="mr-2"
                <?= isset($_POST['doar_admin']) ? 'checked' : '' ?>>
            <span>Vizibil doar pentru admin</span>
        </label>
        <?php else: ?>
            <p class="text-xs text-gray-500 mb-4">
                Documentul încărcat de tine va fi vizibil tuturor utilizatorilor.
            </p>
        <?php endif; ?>

        <div>
            <button class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
                Încarcă
            </button>
            <a href="/flotatrans/Birocratie/index"
               class="ml-2 text-gray-600 hover:underline">
                Renunță
            </a>
        </div>
    </form>

</div>
</body>
</html>
