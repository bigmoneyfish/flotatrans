<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireAdmin();

$masina_id = (int)($_GET['masina_id'] ?? 0);

// camion pt header
$camion = null;
if ($masina_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM masini WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $masina_id);
    $stmt->execute();
    $camion = $stmt->get_result()->fetch_assoc();
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $masina_id = (int)($_POST['masina_id'] ?? 0);
    $data_start = $_POST['data_start'] ?? '';
    $data_end   = $_POST['data_end'] ?? '';
    $valoare    = $_POST['valoare'] ?? '';
    $nr_polita  = trim($_POST['nr_polita'] ?? '');

    if ($masina_id <= 0) $errors[] = "Selectează camionul.";
    if (!$data_start) $errors[] = "Data de început este obligatorie.";
    if (!$data_end)   $errors[] = "Data de sfârșit este obligatorie.";
    if ($valoare === '' || $valoare <= 0) $errors[] = "Valoarea poliței este obligatorie.";

    $fisier_path = null;

    if (!empty($_FILES['fisier']['name'])) {
        $uploadDirFs = __DIR__ . "/../../uploads/asigurare_cmr";
        if (!is_dir($uploadDirFs)) {
            mkdir($uploadDirFs, 0777, true);
        }

        $ext = pathinfo($_FILES['fisier']['name'], PATHINFO_EXTENSION);
        $base = pathinfo($_FILES['fisier']['name'], PATHINFO_FILENAME);
        $base = preg_replace('/[^a-zA-Z0-9_\-]/','_', $base);
        $filename = time() . "_" . $base . "." . $ext;

        $targetFs  = $uploadDirFs . "/" . $filename;
        $targetWeb = "/flotatrans/uploads/asigurare_cmr/" . $filename;

        if (move_uploaded_file($_FILES['fisier']['tmp_name'], $targetFs)) {
            $fisier_path = $targetWeb;
        } else {
            $errors[] = "Nu s-a putut încărca fișierul.";
        }
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO asigurare_cmr (masina_id, data_start, data_end, valoare, nr_polita, fisier)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $val_db = (float)$valoare;
        $stmt->bind_param("issdss",
            $masina_id,
            $data_start,
            $data_end,
            $val_db,
            $nr_polita,
            $fisier_path
        );
        $stmt->execute();

        header("Location: /flotatrans/modules/Masini/view.php?id=" . $masina_id);
        exit();
    }
}

$masini = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare ASC");
?>
<!DOCTYPE html>
<html>
<head>
<title>Adaugă CMR</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

    <h1 class="text-2xl font-bold mb-4">Adaugă asigurare CMR</h1>

    <?php if ($camion): ?>
        <p class="mb-4 text-gray-700">
            Camion: <b><?= htmlspecialchars($camion['numar_inmatriculare']) ?></b>
        </p>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <label class="font-semibold">Camion</label>
        <select name="masina_id" class="w-full border p-2 rounded mb-4" required>
            <option value="">-- selectează --</option>
            <?php while ($m = $masini->fetch_assoc()): ?>
                <option value="<?= $m['id'] ?>"
                    <?= $m['id'] == $masina_id ? 'selected' : '' ?>>
                    <?= htmlspecialchars($m['numar_inmatriculare']) ?>
                </option>
            <?php endwhile; ?>
        </select>

        <label class="font-semibold">Data începerii</label>
        <input type="date" name="data_start"
               value="<?= htmlspecialchars($_POST['data_start'] ?? '') ?>"
               class="w-full border p-2 rounded mb-4" required>

        <label class="font-semibold">Data expirării</label>
        <input type="date" name="data_end"
               value="<?= htmlspecialchars($_POST['data_end'] ?? '') ?>"
               class="w-full border p-2 rounded mb-4" required>

        <label class="font-semibold">Valoare poliță (lei)</label>
        <input type="number" step="0.01" name="valoare"
               value="<?= htmlspecialchars($_POST['valoare'] ?? '') ?>"
               class="w-full border p-2 rounded mb-4" required>

        <label class="font-semibold">Număr poliță</label>
        <input type="text" name="nr_polita"
               value="<?= htmlspecialchars($_POST['nr_polita'] ?? '') ?>"
               class="w-full border p-2 rounded mb-4">

        <label class="font-semibold">Fișier poliță</label>
        <input type="file" name="fisier"
               class="w-full border p-2 rounded mb-4">

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Salvează
        </button>
    </form>

</div>
</body>
</html>
