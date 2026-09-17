<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');

// filtre simple
$search = isset($_GET['q']) ? trim($_GET['q']) : '';
$onlyActive = isset($_GET['activ']) ? (int)$_GET['activ'] : 0;

$sql = "SELECT * FROM angajati WHERE 1";
$params = [];

if ($search !== '') {
    $searchEsc = $conn->real_escape_string($search);
    $sql .= " AND (nume LIKE '%$searchEsc%' OR functie LIKE '%$searchEsc%' OR telefon LIKE '%$searchEsc%')";
}

if ($onlyActive === 1) {
    $sql .= " AND activ = 1";
}

$sql .= " ORDER BY data_angajarii ASC, nume ASC";

$angajati = $conn->query($sql);

include "../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <h2 class="text-2xl font-bold">Angajați</h2>

    <?php if ($isAdmin): ?>
        <a href="add.php" class="px-3 py-1.5 bg-green-600 text-white rounded text-xs hover:bg-green-700">
            + Adaugă angajat
        </a>
    <?php endif; ?>
</div>

<form method="get" class="bg-white border rounded-lg p-3 mb-4 text-sm flex flex-wrap gap-3 items-end">
    <div>
        <label class="block text-xs font-semibold mb-1">Căutare</label>
        <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="border rounded px-2 py-1 text-sm">
    </div>
    <div class="flex items-center gap-2">
       <input type="hidden" name="activ" value="0">

<input type="checkbox" name="activ" value="1" id="f-activ"
       <?= $onlyActive === 1 ? 'checked' : '' ?>>
<label for="f-activ" class="text-xs font-semibold">Doar activi</label>
    </div>
    <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white rounded text-xs hover:bg-blue-700">
        Aplică
    </button>
</form>

<div class="bg-white border rounded-lg overflow-x-auto">
    <table class="w-full text-xs">
        <thead class="bg-gray-100 text-[11px] uppercase text-gray-600">
            <tr>
                <th class="px-2 py-1 border text-left">Nr</th>
                <th class="px-2 py-1 border text-left">Nume</th>
                <th class="px-2 py-1 border text-left">Funcție</th>
                <th class="px-2 py-1 border text-left">Telefon</th>
                <th class="px-2 py-1 border text-left">Data angajării</th>
                <th class="px-2 py-1 border text-left">Status</th>
                <th class="px-2 py-1 border text-right">Acțiuni</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($angajati->num_rows === 0): ?>
            <tr>
                <td colspan="7" class="px-2 py-3 text-center text-gray-500">Nu există angajați.</td>
            </tr>
        <?php else: ?>
            <?php $nr = 0; while($a = $angajati->fetch_assoc()): $nr++; ?>
                <tr class="border-t">
                    <td class="px-2 py-1 border"><?= $nr ?></td>
                    <td class="px-2 py-1 border"><?= htmlspecialchars($a['nume']) ?></td>
                    <td class="px-2 py-1 border"><?= htmlspecialchars($a['functie']) ?></td>
                    <td class="px-2 py-1 border"><?= htmlspecialchars($a['telefon']) ?></td>
                    <td class="px-2 py-1 border">
                        <?= $a['data_angajarii'] ? htmlspecialchars($a['data_angajarii']) : '-' ?>
                    </td>
                    <td class="px-2 py-1 border">
                        <?php if ($a['activ']): ?>
                            <span class="inline-block px-2 py-0.5 text-[10px] rounded bg-green-100 text-green-700">Activ</span>
                        <?php else: ?>
                            <span class="inline-block px-2 py-0.5 text-[10px] rounded bg-red-100 text-red-700">Inactiv</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-2 py-1 border text-right space-x-1">
                        <a href="view.php?id=<?= $a['id'] ?>" class="px-2 py-0.5 bg-gray-200 rounded hover:bg-gray-300">View</a>
                        <?php if ($isAdmin): ?>
                            <a href="edit.php?id=<?= $a['id'] ?>" class="px-2 py-0.5 bg-amber-500 text-white rounded hover:bg-amber-600">Edit</a>
                            <a href="delete.php?id=<?= $a['id'] ?>" 
                               onclick="return confirm('Sigur ștergi acest angajat?');"
                               class="px-2 py-0.5 bg-red-600 text-white rounded hover:bg-red-700">Del</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php include "../../layout/footer.php"; ?>
