<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');

// Folder upload formulare
$uploadDir = "../../uploads/formulare/";
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}

// Upload exemplare (Word/Excel/PDF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['fisier'])) {
    $denumire   = trim($_POST['denumire'] ?? '') ?: 'Formular';
    $doar_admin = $isAdmin && isset($_POST['doar_admin']) ? 1 : 0;

    $file = $_FILES['fisier'];
    if (($file['error'] ?? UPLOAD_ERR_OK) === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])) {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['pdf','doc','docx','xls','xlsx'];

        if (!in_array($ext, $allowed, true)) {
            header("Location: /flotatrans/Formulare/index?err=tip_invalid");
            exit;
        }

        $newName = uniqid('formular_', true) . "." . $ext;
        $dest = $uploadDir . $newName;

        if (move_uploaded_file($file['tmp_name'], $dest)) {
            $stmt = $conn->prepare(
                "INSERT INTO formulare_uploads (denumire, fisier, tip_mime, marime, uploaded_by, doar_admin) VALUES (?, ?, ?, ?, ?, ?)"
            );
            $mime = $file['type'] ?? '';
            $size = (int)($file['size'] ?? 0);
            $uid  = (int)($_SESSION['user']['id'] ?? 0);
            $stmt->bind_param('sssiii', $denumire, $newName, $mime, $size, $uid, $doar_admin);
            $stmt->execute();

            header("Location: /flotatrans/Formulare/index?ok=1");
            exit;
        }

        header("Location: /flotatrans/Formulare/index?err=upload");
        exit;
    }
    header("Location: /flotatrans/Formulare/index?err=upload");
    exit;
}

// Lista exemplare încărcate
// Non-admin vede doar documentele cu doar_admin = 0
if ($isAdmin) {
    $exemplare = $conn->query("SELECT fu.*, u.name AS user_name FROM formulare_uploads fu LEFT JOIN users u ON u.id = fu.uploaded_by ORDER BY fu.uploaded_at DESC");
} else {
    $exemplare = $conn->query("SELECT fu.*, u.name AS user_name FROM formulare_uploads fu LEFT JOIN users u ON u.id = fu.uploaded_by WHERE fu.doar_admin = 0 ORDER BY fu.uploaded_at DESC");
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Formulare</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-4xl">

    <h1 class="text-3xl font-bold mb-6">📄 Formulare tipizate</h1>

    <p class="mb-6 text-gray-700">
        Alege tipul de formular, completează câmpurile și la final poți imprima
        sau salva în PDF folosind funcția de <b>Print to PDF</b> din browser.
    </p>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

        <a href="/flotatrans/modules/Formulare/generate.php?type=cerere_concediu"
           class="block bg-white shadow rounded-lg p-5 hover:bg-blue-50 transition">
            <h2 class="font-semibold text-lg mb-2">📝 Cerere concediu</h2>
            <p class="text-sm text-gray-600">Cerere standard de concediu de odihnă.</p>
        </a>

        <a href="/flotatrans/modules/Formulare/generate.php?type=cerere_concediu_fara_plata"
           class="block bg-white shadow rounded-lg p-5 hover:bg-blue-50 transition">
            <h2 class="font-semibold text-lg mb-2">📝 Cerere concediu fără plată</h2>
            <p class="text-sm text-gray-600">Pentru situații speciale, concediu fără plată.</p>
        </a>

        <a href="/flotatrans/modules/Formulare/generate.php?type=cerere_invoire"
           class="block bg-white shadow rounded-lg p-5 hover:bg-blue-50 transition">
            <h2 class="font-semibold text-lg mb-2">📝 Cerere învoire</h2>
            <p class="text-sm text-gray-600">Învoire câteva ore / o zi.</p>
        </a>

        <a href="/flotatrans/modules/Formulare/generate.php?type=cerere_demisie"
           class="block bg-white shadow rounded-lg p-5 hover:bg-blue-50 transition">
            <h2 class="font-semibold text-lg mb-2">📄 Cerere demisie</h2>
            <p class="text-sm text-gray-600">Model standard de demisie.</p>
        </a>

        <a href="/flotatrans/modules/Formulare/generate.php?type=adeverinta_angajare"
           class="block bg-white shadow rounded-lg p-5 hover:bg-blue-50 transition">
            <h2 class="font-semibold text-lg mb-2">📑 Adeverință angajare</h2>
            <p class="text-sm text-gray-600">Adeverință simplă că persoana este angajată.</p>
        </a>

        <a href="/flotatrans/modules/Formulare/generate.php?type=adeverinta_venit"
           class="block bg-white shadow rounded-lg p-5 hover:bg-blue-50 transition">
            <h2 class="font-semibold text-lg mb-2">📑 Adeverință de venit</h2>
            <p class="text-sm text-gray-600">Pentru bancă / instituții – venit lunar.</p>
        </a>

    </div>

    <hr class="my-10">

    <div class="bg-white rounded-lg shadow p-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-2xl font-bold">📎 Exemplare (Word / Excel / PDF)</h2>
        </div>

        <?php if (isset($_GET['ok'])): ?>
            <div class="bg-green-100 text-green-800 p-3 rounded mb-4">Fișier încărcat cu succes.</div>
        <?php endif; ?>
        <?php if (isset($_GET['err']) && $_GET['err']==='tip_invalid'): ?>
            <div class="bg-red-100 text-red-800 p-3 rounded mb-4">Tip fișier invalid. Acceptate: PDF, DOC/DOCX, XLS/XLSX.</div>
        <?php elseif (isset($_GET['err'])): ?>
            <div class="bg-red-100 text-red-800 p-3 rounded mb-4">Nu am putut încărca fișierul. Încearcă din nou.</div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-6 bg-gray-50 p-4 rounded">
            <div class="md:col-span-1">
                <label class="block text-xs font-semibold mb-1">Denumire document</label>
                <input type="text" name="denumire" class="w-full border rounded px-2 py-2 text-sm" placeholder="ex: Cerere concediu (Word)">
            </div>
            <div class="md:col-span-2">
                <label class="block text-xs font-semibold mb-1">Fișier (PDF/DOC/DOCX/XLS/XLSX)</label>
                <input type="file" name="fisier" required class="w-full border rounded px-2 py-2 text-sm" accept=".pdf,.doc,.docx,.xls,.xlsx">
            </div>
            <?php if ($isAdmin): ?>
            <div class="md:col-span-3">
                <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                    <input type="checkbox" name="doar_admin" value="1"
                           class="w-4 h-4 accent-red-600 rounded">
                    <span class="text-sm font-semibold text-red-700">🔒 Doar pentru administrator</span>
                    <span class="text-xs text-gray-500">(documentul nu va fi vizibil celorlalți utilizatori)</span>
                </label>
            </div>
            <?php endif; ?>
            <div class="md:col-span-3">
                <button class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700 text-sm">Încarcă</button>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm border">
                <thead class="bg-gray-100 text-xs uppercase text-gray-600">
                    <tr>
                        <th class="p-2 border text-left">Denumire</th>
                        <th class="p-2 border text-left">Încărcat de</th>
                        <th class="p-2 border text-left">Data</th>
                        <?php if ($isAdmin): ?>
                        <th class="p-2 border text-center">Vizibilitate</th>
                        <?php endif; ?>
                        <th class="p-2 border text-center">Acțiuni</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($exemplare && $exemplare->num_rows): ?>
                        <?php while($f = $exemplare->fetch_assoc()): ?>
                            <tr class="border-t hover:bg-gray-50 <?= $isAdmin && $f['doar_admin'] ? 'bg-red-50' : '' ?>">
                                <td class="p-2 border font-semibold">
                                    <?= htmlspecialchars($f['denumire']) ?>
                                    <?php if ($isAdmin && $f['doar_admin']): ?>
                                        <span class="ml-1 text-xs text-red-600 font-bold">🔒 Admin</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-2 border"><?= htmlspecialchars($f['user_name'] ?? '-') ?></td>
                                <td class="p-2 border"><?= htmlspecialchars($f['uploaded_at']) ?></td>
                                <?php if ($isAdmin): ?>
                                <td class="p-2 border text-center">
                                    <?php if ($f['doar_admin']): ?>
                                        <a href="/flotatrans/modules/Formulare/toggle_visibility.php?id=<?= (int)$f['id'] ?>"
                                           class="inline-flex items-center gap-1 px-2 py-1 rounded bg-red-50 text-xs text-red-700 font-semibold hover:bg-red-100 hover:underline"
                                           title="Click pentru schimbare în Public">
                                            🔒 Doar admin
                                        </a>
                                    <?php else: ?>
                                        <a href="/flotatrans/modules/Formulare/toggle_visibility.php?id=<?= (int)$f['id'] ?>"
                                           class="inline-flex items-center gap-1 px-2 py-1 rounded bg-green-50 text-xs text-green-700 font-semibold hover:bg-green-100 hover:underline"
                                           title="Click pentru schimbare în Doar admin">
                                            🌐 Public
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>
                                <td class="p-2 border text-center whitespace-nowrap">
                                    <a class="text-blue-600 hover:underline" href="/flotatrans/modules/Formulare/download.php?id=<?= (int)$f['id'] ?>">Descarcă</a>
                                    <?php if ($isAdmin): ?>
                                        · <a class="text-red-600 hover:underline" href="/flotatrans/modules/Formulare/delete.php?id=<?= (int)$f['id'] ?>" onclick="return confirm('Ștergi acest fișier?')">Șterge</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="<?= $isAdmin ? 5 : 4 ?>" class="p-4 text-center text-gray-500">Nu există fișiere încărcate.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

</body>
</html>
