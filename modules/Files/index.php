<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$userRole = $_SESSION['user']['role'] ?? '';
$isAdmin     = ($userRole === 'admin');
$isSecretary = ($userRole === 'secretar');

$entitati_permises = [
    "masini",
    "remorci",
    "documente",
    "mentenanta",
    "curse",
    "cheltuieli_admin",
    "soferi",
    "intretinere"
];

$categorii_documente = [
    "talon"          => "Talon",
    "civ"            => "CIV",
    "rca"            => "RCA",
    "tahograf"       => "Verificare Tahograf",
    "copie_conforma" => "Copie conformă",
];

$type = $_GET['type'] ?? '';
$id   = intval($_GET['id'] ?? 0);
$cat  = $_GET['cat'] ?? '';

if (!in_array($type, $entitati_permises)) {
    die("Tip entitate invalid.");
}

if ($id <= 0) {
    die("ID invalid.");
}

if ($cat !== '' && !isset($categorii_documente[$cat])) {
    $cat = '';
}
$catLabel = $cat ? $categorii_documente[$cat] : '';
$catUrl   = $cat ? "&cat=" . urlencode($cat) : '';

// Coloana `categorie` (auto-migrare, pattern folosit și în Documente/add.php)
$chkCat = $conn->query("SHOW COLUMNS FROM files_uploads LIKE 'categorie'");
if ($chkCat && $chkCat->num_rows === 0) {
    $conn->query("ALTER TABLE files_uploads ADD categorie VARCHAR(50) NULL AFTER entitate_id");
}

// FOLDER DESTINATIE
$folder = "../../uploads/$type/";
if (!is_dir($folder)) mkdir($folder, 0777, true);

// Upload fișier
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_FILES['fisier'])) {

    $denumire = trim($_POST['denumire']) ?: "Document";

    $file = $_FILES['fisier'];
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $newName = uniqid() . "." . $ext;

    $destination = $folder . $newName;

    if (move_uploaded_file($file['tmp_name'], $destination)) {

        $catInsert = $cat ?: null;
        $stmt = $conn->prepare("
            INSERT INTO files_uploads (entitate, entitate_id, categorie, denumire, fisier, tip_mime, marime, uploaded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            "sissssii",
            $type,
            $id,
            $catInsert,
            $denumire,
            $newName,
            $file['type'],
            $file['size'],
            $_SESSION['user']['id']
        );
        $stmt->execute();

        addLog($conn, "Fișier încărcat", "Entitate: $type, ID: $id, Categorie: " . ($cat ?: '-') . ", Nume: $denumire");

        header("Location: ?type=$type&id=$id{$catUrl}&ok=1");
        exit();
    }
}

// Edit denumire (secretar + admin)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['edit_id']) && ($isAdmin || $isSecretary)) {
    $edit_id   = (int)($_POST['edit_id'] ?? 0);
    $new_name  = trim($_POST['new_denumire'] ?? '');
    $new_desc  = trim($_POST['new_descriere'] ?? '');
    if ($edit_id > 0 && $new_name !== '') {
        $stmt = $conn->prepare("UPDATE files_uploads SET denumire=?, descriere=? WHERE id=? AND entitate=? AND entitate_id=?");
        $stmt->bind_param('ssisi', $new_name, $new_desc, $edit_id, $type, $id);
        $stmt->execute();
        addLog($conn, "Fișier editat", "ID: $edit_id, Entitate: $type, Denumire nouă: $new_name");
    }
    header("Location: ?type=$type&id=$id{$catUrl}&saved=1");
    exit();
}

// Lista fișiere
$whereCat = $cat ? " AND categorie='" . $conn->real_escape_string($cat) . "'" : "";
$files = $conn->query("
    SELECT * FROM files_uploads
    WHERE entitate='$type' AND entitate_id=$id $whereCat
    ORDER BY upload_at DESC
");
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Documente <?= ucfirst($type) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-6 md:mt-10 max-w-3xl px-4 md:px-0">
<div class="bg-white p-4 md:p-6 rounded shadow">

    <h1 class="text-3xl font-bold mb-2">
        Documente<?= $catLabel ? " — " . htmlspecialchars($catLabel) : "" ?> — <?= ucfirst($type) ?> (ID <?= $id ?>)
    </h1>

    <?php if ($type === "masini"): ?>
        <a href="/flotatrans/modules/Masini/view.php?id=<?= $id ?>"
           class="text-blue-600 hover:underline text-sm">← Înapoi la mașină</a>
    <?php endif; ?>

    <!-- Categorii -->
    <div class="flex flex-wrap gap-2 mt-4 mb-6">
        <a href="?type=<?= $type ?>&id=<?= $id ?>"
           class="px-3 py-1 rounded text-sm <?= $cat === '' ? 'bg-blue-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300' ?>">
            Toate
        </a>
        <?php foreach ($categorii_documente as $k => $lbl): ?>
            <a href="?type=<?= $type ?>&id=<?= $id ?>&cat=<?= $k ?>"
               class="px-3 py-1 rounded text-sm <?= $cat === $k ? 'bg-blue-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300' ?>">
                <?= htmlspecialchars($lbl) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (isset($_GET['ok'])): ?>
        <div class="bg-green-200 text-green-800 p-3 rounded mb-4">
            Fișier încărcat cu succes!
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['saved'])): ?>
        <div class="bg-blue-100 text-blue-800 p-3 rounded mb-4">
            Modificările au fost salvate.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['deleted'])): ?>
        <div class="bg-yellow-100 text-yellow-800 p-3 rounded mb-4">
            Fișierul a fost șters.
        </div>
    <?php endif; ?>

    <!-- Upload -->
    <form method="POST" enctype="multipart/form-data"
          class="border p-4 rounded mb-6 bg-gray-50">
        
        <label class="font-semibold">Denumire document</label>
        <input type="text" name="denumire" class="w-full p-2 border rounded mb-3"
               value="<?= htmlspecialchars($catLabel) ?>"
               placeholder="Ex: RCA, Act identitate, Contract leasing">

        <label class="font-semibold">Fișier</label>
        <input type="file" name="fisier" required
               class="w-full p-2 border rounded mb-3">

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Încarcă document
        </button>
    </form>

    <h2 class="text-xl font-semibold mb-3">Documente existente</h2>

    <div class="space-y-3">
        <?php 
        $now = time();
        while ($f = $files->fetch_assoc()): 
            $upload_ts = strtotime($f['upload_at']);
            $days_old  = ($now - $upload_ts) / 86400;
            $can_delete_secretary = $isSecretary && $days_old <= 7;
        ?>
            <div class="bg-gray-100 p-3 rounded border">

                <!-- Mod vizualizare normal -->
                <div class="flex justify-between items-start" id="view-<?= $f['id'] ?>">
                    <div>
                        <p class="font-bold">
                            <?= htmlspecialchars($f['denumire']) ?>
                            <?php if (!empty($f['categorie']) && isset($categorii_documente[$f['categorie']])): ?>
                                <span class="ml-2 text-xs bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded">
                                    <?= htmlspecialchars($categorii_documente[$f['categorie']]) ?>
                                </span>
                            <?php endif; ?>
                        </p>
                        <?php if (!empty($f['descriere'])): ?>
                            <p class="text-sm text-gray-500 italic"><?= htmlspecialchars($f['descriere']) ?></p>
                        <?php endif; ?>
                        <p class="text-sm text-gray-600">
                            Încărcat la: <?= $f['upload_at'] ?>
                            <?php if ($isSecretary && $days_old > 7): ?>
                                <span class="ml-2 text-xs text-red-500">(ștergerea nu mai este posibilă — peste 7 zile)</span>
                            <?php endif; ?>
                        </p>
                    </div>

                    <div class="flex gap-3 shrink-0 ml-4">

                        <a href="/flotatrans/uploads/<?= $type ?>/<?= $f['fisier'] ?>"
                           download
                           class="text-blue-600 font-semibold hover:underline">
                            Descarcă
                        </a>

                        <?php if ($isAdmin || $isSecretary): ?>
                            <button onclick="toggleEdit(<?= $f['id'] ?>)"
                                    class="text-yellow-600 font-semibold hover:underline">
                                Editează
                            </button>
                        <?php endif; ?>

                        <?php if ($isAdmin || $can_delete_secretary): ?>
                            <a href="delete.php?id=<?= $f['id'] ?>&type=<?= $type ?>&entitate_id=<?= $id ?><?= $catUrl ?>"
                               onclick="return confirm('Ștergi acest document?');"
                               class="text-red-600 font-semibold hover:underline">
                                Șterge
                            </a>
                        <?php endif; ?>

                    </div>
                </div>

                <!-- Formular editare (ascuns implicit) -->
                <?php if ($isAdmin || $isSecretary): ?>
                <form method="POST" id="edit-<?= $f['id'] ?>" class="hidden mt-3 border-t pt-3 space-y-2">
                    <input type="hidden" name="edit_id" value="<?= $f['id'] ?>">
                    <div>
                        <label class="text-xs font-semibold text-gray-600">Denumire</label>
                        <input type="text" name="new_denumire"
                               value="<?= htmlspecialchars($f['denumire']) ?>"
                               class="w-full border rounded px-2 py-1 text-sm" required>
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-gray-600">Descriere</label>
                        <input type="text" name="new_descriere"
                               value="<?= htmlspecialchars($f['descriere'] ?? '') ?>"
                               class="w-full border rounded px-2 py-1 text-sm"
                               placeholder="Descriere opțională">
                    </div>
                    <div class="flex gap-2">
                        <button class="bg-green-600 text-white px-3 py-1 rounded text-sm hover:bg-green-700">Salvează</button>
                        <button type="button" onclick="toggleEdit(<?= $f['id'] ?>)"
                                class="bg-gray-300 text-gray-700 px-3 py-1 rounded text-sm hover:bg-gray-400">Anulează</button>
                    </div>
                </form>
                <?php endif; ?>

            </div>
        <?php endwhile; ?>
    </div>

</div>
</div>

<script>
function toggleEdit(id) {
    const view = document.getElementById('view-' + id);
    const edit = document.getElementById('edit-' + id);
    view.classList.toggle('hidden');
    edit.classList.toggle('hidden');
}
</script>

</body>
</html>
