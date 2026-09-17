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

/* ===================== EDIT INLINE ===================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_id']) && $canEdit) {
    $edit_id  = (int)($_POST['edit_id'] ?? 0);
    $new_den  = trim($_POST['new_denumire'] ?? '');
    $new_desc = trim($_POST['new_descriere'] ?? '');
    if ($edit_id > 0 && $new_den !== '') {
        $stmt = $conn->prepare("UPDATE birocratie_transport_scanate_bursa SET denumire=?, descriere=? WHERE id=?");
        $stmt->bind_param('ssi', $new_den, $new_desc, $edit_id);
        $stmt->execute();
        addLog($conn, "Transport Bursa editat (secretar)", "ID: $edit_id, Denumire nouă: $new_den");
    }
    header("Location: /flotatrans/Birocratie/index_transport_bursa?saved=1");
    exit;
}

/* ===================== SORT ===================== */
$allowedSort = ['denumire' => 't.denumire', 'descriere' => 't.descriere', 'data_doc' => 't.data_doc', 'user_name' => 'u.name'];
$sortKey = $_GET['sort'] ?? 'data_doc';
$sortDir = strtolower($_GET['dir'] ?? 'desc') === 'desc' ? 'DESC' : 'ASC';
if (!array_key_exists($sortKey, $allowedSort)) { $sortKey = 'descriere'; }
$sortCol = $allowedSort[$sortKey];

/* ===================== DOCUMENTE TRANSPORT BURSA ===================== */
$sql = "
    SELECT t.*, u.name AS user_name
    FROM birocratie_transport_scanate_bursa t
    LEFT JOIN users u ON t.incarcat_de = u.id
    WHERE 1
";

$params = [];
$types  = "";

if (!$isAdmin) {
    $sql .= " AND t.doar_admin = 0";
}

if (!empty($_GET['data'])) {
    $sql .= " AND DATE(t.data_doc) = ?";
    $params[] = $_GET['data'];
    $types .= "s";
}

if (!empty($_GET['denumire'])) {
    $sql .= " AND t.denumire LIKE ?";
    $params[] = "%" . $_GET['denumire'] . "%";
    $types .= "s";
}

if (!empty($_GET['descriere'])) {
    $sql .= " AND t.descriere LIKE ?";
    $params[] = "%" . $_GET['descriere'] . "%";
    $types .= "s";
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
    <title>Documente transport scanate Bursa</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-3xl font-bold">Documente transport scanate Bursa</h1>
        <a href="/flotatrans/Birocratie/add_transport_bursa"
           class="bg-emerald-600 text-white px-4 py-2 rounded hover:bg-emerald-700 text-sm">
            + Încarcă document transport Bursa
        </a>
    </div>

    <?php if (isset($_GET['saved'])): ?>
        <div class="bg-blue-100 text-blue-800 p-3 rounded mb-4">Modificările au fost salvate.</div>
    <?php endif; ?>
    <?php if (isset($_GET['deleted'])): ?>
        <div class="bg-yellow-100 text-yellow-800 p-3 rounded mb-4">Documentul a fost șters.</div>
    <?php endif; ?>

    <!-- FILTRE + SORTARE -->
    <form method="GET" class="bg-white shadow rounded-lg p-4 mb-6 flex flex-wrap gap-3 items-end">
        <div class="flex flex-col gap-1">
            <label class="text-xs text-gray-500 font-medium">Dată document</label>
            <input type="date" name="data"
                   value="<?= htmlspecialchars($_GET['data'] ?? '') ?>"
                   class="border p-2 rounded text-sm">
        </div>
        <div class="flex flex-col gap-1">
            <label class="text-xs text-gray-500 font-medium">Denumire</label>
            <input type="text" name="denumire"
                   value="<?= htmlspecialchars($_GET['denumire'] ?? '') ?>"
                   placeholder="Caută denumire..."
                   class="border p-2 rounded text-sm">
        </div>
        <div class="flex flex-col gap-1">
            <label class="text-xs text-gray-500 font-medium">Descriere</label>
            <input type="text" name="descriere"
                   value="<?= htmlspecialchars($_GET['descriere'] ?? '') ?>"
                   placeholder="Caută descriere..."
                   class="border p-2 rounded text-sm">
        </div>
        <div class="flex flex-col gap-1">
            <label class="text-xs text-gray-500 font-medium">Sortare</label>
            <select name="sort" class="border p-2 rounded text-sm">
                <?php
                $sortOptions = [
                    'descriere' => 'Descriere',
                    'denumire'  => 'Denumire',
                    'data_doc'  => 'Dată document',
                    'user_name' => 'Încărcat de',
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
        <button class="bg-gray-800 text-white px-4 py-2 rounded text-sm h-[38px]">Aplică</button>
        <a href="/flotatrans/Birocratie/index_transport_bursa" class="text-gray-500 text-sm py-2 hover:underline">Reset</a>
    </form>

    <!-- TABEL -->
    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 text-xs uppercase">
            <tr>
                <th class="p-3 text-left"><?= sortLink('denumire', 'Denumire', $sortKey, $sortDir) ?></th>
                <th class="p-3 text-left"><?= sortLink('descriere', 'Descriere', $sortKey, $sortDir) ?></th>
                <th class="p-3 text-center">Vizibilitate</th>
                <th class="p-3 text-left"><?= sortLink('user_name', 'Încărcat de', $sortKey, $sortDir) ?></th>
                <th class="p-3 text-center"><?= sortLink('data_doc', 'Data doc', $sortKey, $sortDir) ?></th>
                <th class="p-3 text-center">Acțiuni</th>
            </tr>
            </thead>
            <tbody>
            <?php
            $now = time();
            while ($d = $docs->fetch_assoc()):
                $ref_ts   = strtotime($d['data_doc']);
                $days_old = ($now - $ref_ts) / 86400;
                $can_delete_sec = $isSecretary && $days_old <= 7;
            ?>
                <tr class="border-t hover:bg-gray-50">
                    <td class="p-3 font-semibold">
                        <div>
                            <span id="den-b-<?= $d['id'] ?>"><?= htmlspecialchars($d['denumire']) ?></span>
                            <?php if ($canEdit): ?>
                            <form method="POST" id="editform-b-<?= $d['id'] ?>" class="hidden mt-2 space-y-1">
                                <input type="hidden" name="edit_id" value="<?= $d['id'] ?>">
                                <input type="text" name="new_denumire"
                                       value="<?= htmlspecialchars($d['denumire']) ?>"
                                       class="w-full border rounded px-2 py-1 text-sm font-normal" required>
                                <input type="text" name="new_descriere"
                                       value="<?= htmlspecialchars($d['descriere'] ?? '') ?>"
                                       class="w-full border rounded px-2 py-1 text-sm font-normal"
                                       placeholder="Descriere">
                                <div class="flex gap-1">
                                    <button class="bg-green-600 text-white text-xs px-2 py-1 rounded">Salvează</button>
                                    <button type="button" onclick="toggleEditB(<?= $d['id'] ?>)"
                                            class="bg-gray-300 text-xs px-2 py-1 rounded">Anulează</button>
                                </div>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="p-3"><?= htmlspecialchars($d['descriere'] ?? '') ?></td>
                    <td class="p-3 text-center"><?= $d['doar_admin'] ? 'Admin' : 'Toți' ?></td>
                    <td class="p-3"><?= htmlspecialchars($d['user_name'] ?: '-') ?></td>
                    <td class="p-3 text-center"><?= date("d.m.Y", strtotime($d['data_doc'])) ?></td>
                    <td class="p-3 text-center space-x-2 whitespace-nowrap">
                        <a href="/flotatrans/Birocratie/download_transport_bursa?id=<?= $d['id'] ?>"
                           class="text-blue-600 hover:underline">Descarcă</a>

                        <?php if ($isAdmin): ?>
                            <a href="/flotatrans/Birocratie/edit_transport_bursa?id=<?= $d['id'] ?>"
                               class="text-indigo-600 hover:underline">Editează</a>
                            <a href="/flotatrans/Birocratie/delete_transport_bursa?id=<?= $d['id'] ?>"
                               onclick="return confirm('Ștergi documentul?');"
                               class="text-red-600 hover:underline">Șterge</a>

                        <?php elseif ($isSecretary): ?>
                            <button onclick="toggleEditB(<?= $d['id'] ?>)"
                                    class="text-yellow-600 hover:underline">Editează</button>
                            <?php if ($can_delete_sec): ?>
                                <a href="/flotatrans/Birocratie/delete_transport_bursa?id=<?= $d['id'] ?>"
                                   onclick="return confirm('Ștergi documentul?');"
                                   class="text-red-600 hover:underline">Șterge</a>
                            <?php else: ?>
                                <span class="text-gray-400 text-xs" title="Permis doar în primele 7 zile">Șterge ✗</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>

            <?php if ($docs->num_rows === 0): ?>
                <tr><td colspan="6" class="p-4 text-center text-gray-500">Nu există documente.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

<script>
function toggleEditB(id) {
    document.getElementById('editform-b-' + id).classList.toggle('hidden');
}
</script>
</body>
</html>
