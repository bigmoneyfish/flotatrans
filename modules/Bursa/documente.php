<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');
$userId  = (int)($_SESSION['user']['id'] ?? 0);

$bursa_id = (int)($_GET['id'] ?? 0);
if ($bursa_id <= 0) {
    die("ID bursă invalid.");
}

// Bursa (pt context)
$stmt = $conn->prepare("
    SELECT b.*,
           a.nume AS sofer_nume,
           m.numar_inmatriculare AS camion_nr,
           r.numar_inmatriculare AS remorca_nr
    FROM bursa b
    LEFT JOIN angajati a ON a.id = b.sofer_id
    LEFT JOIN masini m ON m.id = b.camion_id
    LEFT JOIN remorci r ON r.id = b.remorca_id
    WHERE b.id = ?
    LIMIT 1
");
$stmt->bind_param("i", $bursa_id);
$stmt->execute();
$bursa = $stmt->get_result()->fetch_assoc();
if (!$bursa) {
    die("Bursa nu există.");
}

$errors = [];

// Upload
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $denumire = trim($_POST['denumire'] ?? '');

    if (!isset($_FILES['fisier']) || $_FILES['fisier']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "Selectează un fișier.";
    }

    if (!$errors) {
        $uploadDirFs = __DIR__ . "/../../uploads/bursa_documente/" . $bursa_id;
        if (!is_dir($uploadDirFs)) {
            mkdir($uploadDirFs, 0777, true);
        }

        $orig = basename($_FILES['fisier']['name']);
        $orig = $orig ?: "document";
        $ext  = pathinfo($orig, PATHINFO_EXTENSION);
        $base = pathinfo($orig, PATHINFO_FILENAME);
        $base = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $base);

        if ($denumire === '') {
            $denumire = $base ?: "Document";
        }

        $safeFile = time() . "_" . $base . ($ext ? "." . $ext : "");

        $targetFs = $uploadDirFs . "/" . $safeFile;

        if (move_uploaded_file($_FILES['fisier']['tmp_name'], $targetFs)) {

            $mime   = $_FILES['fisier']['type'] ?? '';
            $size   = (int)($_FILES['fisier']['size'] ?? 0);

            $ins = $conn->prepare("
                INSERT INTO bursa_documente
                    (bursa_id, denumire, fisier, tip_mime, marime, uploaded_by)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $ins->bind_param("isssii", $bursa_id, $denumire, $safeFile, $mime, $size, $userId);
            $ins->execute();

            addLog($conn, "Document incarcat bursa", "Bursa ID: $bursa_id, Denumire: $denumire, Fisier: $safeFile");

            header("Location: /flotatrans/modules/Bursa/documente.php?id=" . $bursa_id . "&ok=1");
            exit();
        } else {
            $errors[] = "Nu s-a putut încărca fișierul.";
        }
    }
}

// Listare
$listStmt = $conn->prepare("
    SELECT d.*, u.name AS user_name
    FROM bursa_documente d
    LEFT JOIN users u ON u.id = d.uploaded_by
    WHERE d.bursa_id = ?
    ORDER BY d.uploaded_at DESC, d.id DESC
");
$listStmt->bind_param("i", $bursa_id);
$listStmt->execute();
$docs = $listStmt->get_result();

include "../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <div>
        <h2 class="text-2xl font-bold">Documente — Bursa #<?= (int)$bursa_id ?></h2>
        <div class="text-sm text-gray-600 mt-1">
            Șofer: <b><?= htmlspecialchars($bursa['sofer_nume'] ?? '-') ?></b> ·
            Camion: <b><?= htmlspecialchars($bursa['camion_nr'] ?? '-') ?></b> ·
            Perioadă: <b><?= htmlspecialchars($bursa['data_start'] ?: '-') ?></b> – <b><?= htmlspecialchars($bursa['data_end'] ?: '-') ?></b>
        </div>
    </div>

    <div class="flex gap-2">
        <a href="/flotatrans/modules/Bursa/view.php?id=<?= (int)$bursa_id ?>"
           class="px-3 py-1.5 bg-gray-600 text-white rounded text-xs hover:bg-gray-700">
            Înapoi la bursă
        </a>
    </div>
</div>

<?php if (isset($_GET['ok'])): ?>
    <div class="bg-green-100 text-green-800 border border-green-200 p-3 rounded mb-4">
        Fișier încărcat cu succes!
    </div>
<?php endif; ?>

<?php if ($errors): ?>
    <div class="bg-red-100 text-red-700 border border-red-200 p-3 rounded mb-4">
        <?php foreach ($errors as $e) echo "• " . htmlspecialchars($e) . "<br>"; ?>
    </div>
<?php endif; ?>

<!-- Upload -->
<form method="POST" enctype="multipart/form-data" class="bg-white border rounded-lg p-4 mb-6 space-y-3">
    <div>
        <label class="block text-xs font-semibold mb-1">Denumire document</label>
        <input type="text" name="denumire"
               class="w-full border rounded px-3 py-2 text-sm"
               placeholder="Ex: CMR, Aviz, Contract, Poze...">
        <p class="text-[11px] text-gray-500 mt-1">Dacă lași gol, denumirea se ia din numele fișierului.</p>
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1">Fișier</label>
        <input type="file" name="fisier" required class="w-full border rounded px-3 py-2 text-sm">
    </div>

    <button class="px-4 py-2 bg-blue-600 text-white rounded text-sm hover:bg-blue-700">
        Încarcă document
    </button>
</form>

<h3 class="text-lg font-bold mb-2">Documente existente</h3>

<div class="space-y-3">
    <?php if ($docs && $docs->num_rows): ?>
        <?php while ($d = $docs->fetch_assoc()): ?>
            <?php
                $canDelete = $isAdmin || ((int)($d['uploaded_by'] ?? 0) === $userId);
                $download = "/flotatrans/uploads/bursa_documente/" . $bursa_id . "/" . rawurlencode($d['fisier']);
            ?>
            <div class="flex items-center justify-between bg-white border rounded-lg p-3">
                <div class="min-w-0">
                    <div class="font-semibold truncate"><?= htmlspecialchars($d['denumire']) ?></div>
                    <div class="text-xs text-gray-600">
                        Încărcat: <?= htmlspecialchars($d['uploaded_at']) ?>
                        <?php if (!empty($d['user_name'])): ?>
                            · de <?= htmlspecialchars($d['user_name']) ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="flex items-center gap-3 shrink-0">
                    <a href="<?= $download ?>"
                       class="text-blue-600 hover:underline text-sm"
                       download>
                        Descarcă
                    </a>

                    <?php if ($canDelete): ?>
                        <a href="/flotatrans/modules/Bursa/documente_delete.php?id=<?= (int)$bursa_id ?>&doc_id=<?= (int)$d['id'] ?>"
                           onclick="return confirm('Ștergi acest document?');"
                           class="text-red-600 hover:underline text-sm">
                            Șterge
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endwhile; ?>
    <?php else: ?>
        <div class="bg-white border rounded-lg p-4 text-gray-500 text-sm">
            Nu există documente încărcate.
        </div>
    <?php endif; ?>
</div>

<?php include "../../layout/footer.php"; ?>
