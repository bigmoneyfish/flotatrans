<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$userRole    = $_SESSION['user']['role'] ?? '';
$isAdmin     = ($userRole === 'admin');
$isSecretary = ($userRole === 'secretara');
$canEdit     = $isAdmin || $isSecretary;

/* ===================== EDIT INLINE (secretar + admin) ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_id']) && $canEdit) {
    $edit_id   = (int)($_POST['edit_id'] ?? 0);
    $new_name  = trim($_POST['new_nume'] ?? '');
    $new_desc  = trim($_POST['new_descriere'] ?? '');
    if ($edit_id > 0 && $new_name !== '') {
        $stmt = $conn->prepare("UPDATE birocratie_documente SET nume=?, descriere=? WHERE id=?");
        $stmt->bind_param('ssi', $new_name, $new_desc, $edit_id);
        $stmt->execute();
        addLog($conn, "Document birocratie editat (secretar)", "ID: $edit_id, Nume nou: $new_name");
    }
    header("Location: /flotatrans/Birocratie/index?saved=1");
    exit;
}

/* ===================== SORT ===================== */
$allowedSort = [
    'descriere' => 'd.descriere',
    'nume'      => 'd.nume',
    'categorie' => 'c.nume',
    'data'      => 'd.incarcat_la',
];
$sortKey = $_GET['sort'] ?? 'data';
$sortDir = strtolower($_GET['dir'] ?? 'desc') === 'desc' ? 'DESC' : 'ASC';
if (!array_key_exists($sortKey, $allowedSort)) { $sortKey = 'descriere'; }
$sortCol = $allowedSort[$sortKey];

/* ===================== CATEGORII DOCUMENTE ===================== */
$cats = $conn->query("SELECT * FROM birocratie_categorii ORDER BY nume ASC");
$catSelect = $_GET['cat'] ?? 'all';

/* ===================== DOCUMENTE NORMALE ===================== */
$sql = "
    SELECT d.*, c.nume AS categorie_nume, u.name AS user_name
    FROM birocratie_documente d
    LEFT JOIN birocratie_categorii c ON d.categorie_id = c.id
    LEFT JOIN users u ON d.incarcat_de = u.id
    WHERE 1
";

$params = [];
$types  = "";

if (!$isAdmin) {
    $sql .= " AND d.doar_admin = 0";
}

if ($catSelect !== 'all' && ctype_digit($catSelect)) {
    $sql .= " AND d.categorie_id = ?";
    $params[] = (int)$catSelect;
    $types .= "i";
}

if (!empty($_GET['cauta'])) {
    $sql .= " AND (d.nume LIKE ? OR d.descriere LIKE ?)";
    $params[] = "%" . $_GET['cauta'] . "%";
    $params[] = "%" . $_GET['cauta'] . "%";
    $types .= "ss";
}

$sql .= " ORDER BY $sortCol $sortDir";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$docs = $stmt->get_result();

function sortLink($col, $label, $currentSort, $currentDir) {
    $newDir = ($currentSort === $col && $currentDir === 'ASC') ? 'desc' : 'asc';
    $arrow  = '';
    if ($currentSort === $col) {
        $arrow = $currentDir === 'ASC' ? ' ↑' : ' ↓';
    }
    $qs = http_build_query(array_merge($_GET, ['sort' => $col, 'dir' => $newDir]));
    return '<a href="?' . htmlspecialchars($qs) . '" class="hover:underline">' . $label . $arrow . '</a>';
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Alte documente</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Alte documente</h1>
        <div class="space-x-2">
            <a href="/flotatrans/Birocratie/add_document"
               class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 text-sm">
                + Încarcă document
            </a>
            <a href="/flotatrans/Birocratie/index_transport"
               class="bg-emerald-600 text-white px-4 py-2 rounded hover:bg-emerald-700 text-sm">
                Documente transport LIDL
            </a>
            <a href="/flotatrans/Birocratie/index_transport_bursa"
               class="bg-emerald-600 text-white px-4 py-2 rounded hover:bg-emerald-700 text-sm">
                Documente transport Bursa
            </a>
            <?php if ($isAdmin): ?>
                <a href="/flotatrans/Birocratie/add_category"
                   class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 text-sm">
                    + Adaugă categorie
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (isset($_GET['saved'])): ?>
        <div class="bg-blue-100 text-blue-800 p-3 rounded mb-4">Modificările au fost salvate.</div>
    <?php endif; ?>
    <?php if (isset($_GET['deleted'])): ?>
        <div class="bg-yellow-100 text-yellow-800 p-3 rounded mb-4">Documentul a fost șters.</div>
    <?php endif; ?>
    <?php if (isset($_GET['uploaded'])): ?>
        <div class="bg-green-100 text-green-800 p-3 rounded mb-4">Documentul a fost încărcat cu succes.</div>
    <?php endif; ?>
    <?php if (isset($_GET['updated'])): ?>
        <div class="bg-blue-100 text-blue-800 p-3 rounded mb-4">Documentul a fost actualizat.</div>
    <?php endif; ?>
    <?php if (isset($_GET['cat_added'])): ?>
        <div class="bg-green-100 text-green-800 p-3 rounded mb-4">Categoria a fost adăugată.</div>
    <?php endif; ?>

    <!-- FILTRE + SORTARE -->
    <form method="GET" class="bg-white rounded-lg shadow p-4 mb-6 flex flex-wrap gap-3 items-end">
        <div class="flex flex-col gap-1">
            <label class="text-xs text-gray-500 font-medium">Categorie</label>
            <select name="cat" class="border rounded p-2 text-sm">
                <option value="all" <?= $catSelect === 'all' ? 'selected' : '' ?>>Toate categoriile</option>
                <?php while ($c = $cats->fetch_assoc()): ?>
                    <option value="<?= $c['id'] ?>" <?= ($catSelect == $c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['nume']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="flex flex-col gap-1">
            <label class="text-xs text-gray-500 font-medium">Caută</label>
            <input type="text" name="cauta"
                   value="<?= htmlspecialchars($_GET['cauta'] ?? '') ?>"
                   placeholder="Denumire sau descriere..."
                   class="border p-2 rounded text-sm">
        </div>
        <div class="flex flex-col gap-1">
            <label class="text-xs text-gray-500 font-medium">Sortare</label>
            <select name="sort" class="border p-2 rounded text-sm">
                <?php
                $sortOptions = [
                    'descriere' => 'Descriere',
                    'nume'      => 'Denumire',
                    'categorie' => 'Categorie',
                    'data'      => 'Data încărcării',
                ];
                foreach ($sortOptions as $k => $v):
                ?>
                    <option value="<?= $k ?>" <?= $sortKey === $k ? 'selected' : '' ?>><?= $v ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex flex-col gap-1">
            <label class="text-xs text-gray-500 font-medium">Direcție</label>
            <select name="dir" class="border p-2 rounded text-sm">
                <option value="asc" <?= $sortDir === 'ASC' ? 'selected' : '' ?>>A → Z / Veche</option>
                <option value="desc" <?= $sortDir === 'DESC' ? 'selected' : '' ?>>Z → A / Recentă</option>
            </select>
        </div>
        <button class="bg-gray-800 text-white text-sm px-4 py-2 rounded h-[38px]">Aplică</button>
        <a href="/flotatrans/Birocratie/index" class="text-gray-500 text-sm py-2 hover:underline">Reset</a>
    </form>

    <!-- TABEL DOCUMENTE -->
    <div class="bg-white shadow rounded-lg overflow-x-auto mb-12">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 text-xs uppercase">
                <tr>
                    <th class="p-3 text-left"><?= sortLink('nume', 'Denumire', $sortKey, $sortDir) ?></th>
                    <th class="p-3 text-left"><?= sortLink('categorie', 'Categorie', $sortKey, $sortDir) ?></th>
                    <th class="p-3 text-left"><?= sortLink('descriere', 'Descriere', $sortKey, $sortDir) ?></th>
                    <th class="p-3 text-center">Vizibilitate</th>
                    <th class="p-3 text-left">Încărcat de</th>
                    <th class="p-3 text-center"><?= sortLink('data', 'Data', $sortKey, $sortDir) ?></th>
                    <th class="p-3 text-center">Acțiuni</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $now = time();
            while ($d = $docs->fetch_assoc()):
                $upload_ts = strtotime($d['incarcat_la']);
                $days_old  = ($now - $upload_ts) / 86400;
                $can_delete_sec = $isSecretary && $days_old <= 7;
            ?>
                <tr class="border-t hover:bg-gray-50" id="row-doc-<?= $d['id'] ?>">
                    <td class="p-3 font-semibold" id="view-doc-<?= $d['id'] ?>">
                        <div class="flex flex-col">
                            <span><?= htmlspecialchars($d['nume']) ?></span>
                            <?php if ($canEdit): ?>
                            <form method="POST" id="editform-doc-<?= $d['id'] ?>" class="hidden mt-2 space-y-1">
                                <input type="hidden" name="edit_id" value="<?= $d['id'] ?>">
                                <input type="text" name="new_nume"
                                       value="<?= htmlspecialchars($d['nume']) ?>"
                                       class="w-full border rounded px-2 py-1 text-sm font-normal" required
                                       placeholder="Denumire">
                                <input type="text" name="new_descriere"
                                       value="<?= htmlspecialchars($d['descriere'] ?? '') ?>"
                                       class="w-full border rounded px-2 py-1 text-sm font-normal"
                                       placeholder="Descriere">
                                <div class="flex gap-1 mt-1">
                                    <button class="bg-green-600 text-white text-xs px-2 py-1 rounded">Salvează</button>
                                    <button type="button" onclick="toggleEditDoc(<?= $d['id'] ?>)"
                                            class="bg-gray-300 text-gray-700 text-xs px-2 py-1 rounded">Anulează</button>
                                </div>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="p-3"><?= htmlspecialchars($d['categorie_nume'] ?: '-') ?></td>
                    <td class="p-3" id="desc-doc-<?= $d['id'] ?>"><?= htmlspecialchars($d['descriere'] ?? '') ?></td>
                    <td class="p-3 text-center"><?= $d['doar_admin'] ? 'Admin' : 'Toți' ?></td>
                    <td class="p-3"><?= htmlspecialchars($d['user_name'] ?: '-') ?></td>
                    <td class="p-3 text-center"><?= date("d.m.Y H:i", strtotime($d['incarcat_la'])) ?></td>
                    <td class="p-3 text-center space-x-2 whitespace-nowrap">
                        <a href="/flotatrans/Birocratie/download?id=<?= $d['id'] ?>" class="text-blue-600 hover:underline">Descarcă</a>

                        <?php if ($isAdmin): ?>
                            <a href="/flotatrans/Birocratie/edit_document?id=<?= $d['id'] ?>" class="text-indigo-600 hover:underline">Editează</a>
                            <a href="/flotatrans/Birocratie/delete_document?id=<?= $d['id'] ?>" class="text-red-600 hover:underline"
                               onclick="return confirm('Ștergi acest document?')">Șterge</a>

                        <?php elseif ($isSecretary): ?>
                            <button onclick="toggleEditDoc(<?= $d['id'] ?>)"
                                    class="text-yellow-600 hover:underline">Editează</button>
                            <?php if ($can_delete_sec): ?>
                                <a href="/flotatrans/Birocratie/delete_document?id=<?= $d['id'] ?>" class="text-red-600 hover:underline"
                                   onclick="return confirm('Ștergi acest document?')">Șterge</a>
                            <?php else: ?>
                                <span class="text-gray-400 text-xs" title="Ștergerea e permisă doar în primele 7 zile">Șterge ✗</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
            <?php if ($docs->num_rows === 0): ?>
                <tr><td colspan="7" class="p-4 text-center text-gray-500">Nu există documente.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function toggleEditDoc(id) {
    document.getElementById('editform-doc-' + id).classList.toggle('hidden');
}
</script>
</body>
</html>
