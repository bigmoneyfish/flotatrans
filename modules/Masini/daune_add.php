<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireAdmin();

$masina_id = $_GET['masina_id'] ?? 0;
$masina_id = (int)$masina_id;

// luăm camionul pentru header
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
    $tip       = $_POST['tip'] ?? '';
    $data      = $_POST['data_daunei'] ?? '';
    $valoare   = $_POST['valoare'] ?? null;
    $descriere = trim($_POST['descriere'] ?? '');
    $status    = $_POST['status'] ?? 'deschisa';

    if ($masina_id <= 0) $errors[] = "Selectează camionul.";
    if (!$tip) $errors[] = "Selectează tipul daunei.";
    if (!$data) $errors[] = "Data daunei este obligatorie.";

    $fisier_path = null;

    if (!empty($_FILES['fisier']['name'])) {
        $uploadDirFs = __DIR__ . "/../../uploads/daune_masini";
        if (!is_dir($uploadDirFs)) {
            mkdir($uploadDirFs, 0777, true);
        }

        $ext = pathinfo($_FILES['fisier']['name'], PATHINFO_EXTENSION);
        $base = pathinfo($_FILES['fisier']['name'], PATHINFO_FILENAME);
        $base = preg_replace('/[^a-zA-Z0-9_\-]/','_', $base);
        $filename = time() . "_" . $base . "." . $ext;

        $targetFs = $uploadDirFs . "/" . $filename;
        $targetWeb = "/flotatrans/uploads/daune_masini/" . $filename;

        if (move_uploaded_file($_FILES['fisier']['tmp_name'], $targetFs)) {
            $fisier_path = $targetWeb;
        } else {
            $errors[] = "Nu s-a putut încărca fișierul.";
        }
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            INSERT INTO daune_masini (masina_id, tip, data_daunei, valoare, descriere, fisier, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $valoare_db = $valoare !== '' ? (float)$valoare : null;
        $stmt->bind_param(
            "issdsss",
            $masina_id,
            $tip,
            $data,
            $valoare_db,
            $descriere,
            $fisier_path,
            $status
        );
        $stmt->execute();

        header("Location: /flotatrans/modules/Masini/view.php?id=" . $masina_id);
        exit();
    }
}

// pentru select, lista camioane
$masini = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare ASC");

// categorii daune (extensibile din modules/Masini/daune_categorii.php, nu doar RCA/CASCO)
$conn->query("CREATE TABLE IF NOT EXISTS daune_categorii (id INT AUTO_INCREMENT PRIMARY KEY, nume VARCHAR(50) NOT NULL UNIQUE)");
if ((int)$conn->query("SELECT COUNT(*) AS c FROM daune_categorii")->fetch_assoc()['c'] === 0) {
    $conn->query("INSERT INTO daune_categorii (nume) VALUES ('RCA'), ('CASCO')");
}
$categoriiDaune = $conn->query("SELECT nume FROM daune_categorii ORDER BY nume");
?>
<!DOCTYPE html>
<html>
<head>
<title>Adaugă daună</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

    <h1 class="text-2xl font-bold mb-4">Adaugă daună</h1>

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

        <label class="font-semibold">Tip daună</label>
        <div class="flex gap-2 mb-4">
            <select name="tip" class="w-full border p-2 rounded" required>
                <option value="">-- selectează --</option>
                <?php while ($cat = $categoriiDaune->fetch_assoc()): ?>
                    <option value="<?= htmlspecialchars($cat['nume']) ?>" <?= (($_POST['tip'] ?? '')==$cat['nume'])?'selected':'' ?>>
                        <?= htmlspecialchars($cat['nume']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
            <a href="/flotatrans/modules/Masini/daune_categorii.php" target="_blank"
               class="whitespace-nowrap px-3 py-2 bg-gray-200 rounded text-sm hover:bg-gray-300" title="Adaugă o categorie nouă">
                + categorie
            </a>
        </div>

        <label class="font-semibold">Data daunei</label>
        <input type="date" name="data_daunei"
               value="<?= htmlspecialchars($_POST['data_daunei'] ?? '') ?>"
               class="w-full border p-2 rounded mb-4" required>

        <label class="font-semibold">Valoare daună (lei)</label>
        <input type="number" step="0.01" name="valoare"
               value="<?= htmlspecialchars($_POST['valoare'] ?? '') ?>"
               class="w-full border p-2 rounded mb-4">

        <label class="font-semibold">Status</label>
        <select name="status" class="w-full border p-2 rounded mb-4">
            <option value="deschisa"  <?= (($_POST['status'] ?? '')=='deschisa')?'selected':'' ?>>Deschisă</option>
            <option value="rezolvata" <?= (($_POST['status'] ?? '')=='rezolvata')?'selected':'' ?>>Rezolvată</option>
        </select>

        <label class="font-semibold">Descriere</label>
        <textarea name="descriere" rows="4"
                  class="w-full border p-2 rounded mb-4"><?= htmlspecialchars($_POST['descriere'] ?? '') ?></textarea>

        <label class="font-semibold">Fișier (pdf/jpg/png etc.)</label>
        <input type="file" name="fisier" class="w-full border p-2 rounded mb-4">

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Salvează
        </button>
    </form>

</div>
</body>
</html>
