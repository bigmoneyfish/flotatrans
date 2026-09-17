<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

$angajat_id = (int)($_GET['angajat_id'] ?? 0);
if ($angajat_id <= 0) die("ID angajat invalid.");

$angajat = $conn->query("SELECT nume FROM angajati WHERE id = $angajat_id")->fetch_assoc();
if (!$angajat) die("Angajatul nu există.");

// categorii daune - comune cu modules/Masini/daune_categorii.php (RCA, CASCO, + orice adaugi acolo sau aici)
$conn->query("CREATE TABLE IF NOT EXISTS daune_categorii (id INT AUTO_INCREMENT PRIMARY KEY, nume VARCHAR(50) NOT NULL UNIQUE)");
if ((int)$conn->query("SELECT COUNT(*) AS c FROM daune_categorii")->fetch_assoc()['c'] === 0) {
    $conn->query("INSERT INTO daune_categorii (nume) VALUES ('RCA'), ('CASCO'), ('Altele')");
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST['data'] ?? '';
    $tip = $_POST['tip'] ?? 'Altele';

    // "+ Categorie nouă" selectat -> o salvam in lista comuna si o folosim direct
    if ($tip === '__new__') {
        $tipNou = trim($_POST['tip_nou'] ?? '');
        if ($tipNou === '') {
            $errors[] = "Introdu numele noii categorii.";
        } else {
            $stmtCat = $conn->prepare("INSERT IGNORE INTO daune_categorii (nume) VALUES (?)");
            $stmtCat->bind_param("s", $tipNou);
            $stmtCat->execute();
            $tip = $tipNou;
        }
    }

    $suma = (float)($_POST['suma'] ?? 0);
    $descriere = trim($_POST['descriere'] ?? '');
    $status = $_POST['status'] ?? 'nerezolvat';

    $are_tva = isset($_POST['are_tva']) ? 1 : 0;
    $tva_procent = $are_tva ? (float)($_POST['tva_procent'] ?? 21) : 0.0;
    $tva_val = $are_tva ? round($suma * $tva_procent / 100, 2) : 0.0;
    $suma_cu_tva = round($suma + $tva_val, 2);

    if ($data === '') $errors[] = "Data este obligatorie.";

    if (empty($errors)) {
        $chkTva = $conn->query("SHOW COLUMNS FROM angajati_daune LIKE 'are_tva'");
        if ($chkTva && $chkTva->num_rows > 0) {
            $stmt = $conn->prepare("INSERT INTO angajati_daune (angajat_id, data, descriere, suma, tip, status, are_tva, tva_valoare, suma_cu_tva) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("issdssidd", $angajat_id, $data, $descriere, $suma, $tip, $status, $are_tva, $tva_val, $suma_cu_tva);
        } else {
            $stmt = $conn->prepare("INSERT INTO angajati_daune (angajat_id, data, descriere, suma, tip, status) VALUES (?,?,?,?,?,?)");
            $stmt->bind_param("issdss", $angajat_id, $data, $descriere, $suma, $tip, $status);
        }
        $stmt->execute();
        header("Location: view.php?id=$angajat_id&tab=daune");
        exit;
    }
}

include "../../layout/header.php";
?>

<h2 class="text-2xl font-bold mb-2">Adaugă daună</h2>
<p class="text-sm mb-4">Angajat: <span class="font-semibold"><?= htmlspecialchars($angajat['nume']) ?></span></p>

<?php if (!empty($errors)): ?>
    <div class="mb-3 bg-red-100 text-red-700 text-xs px-3 py-2 rounded">
        <?= implode("<br>", array_map('htmlspecialchars', $errors)) ?>
    </div>
<?php endif; ?>

<form method="post" class="bg-white border rounded-lg p-4 space-y-4 text-sm max-w-xl">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Data *</label>
            <input type="date" name="data" class="w-full border rounded px-2 py-1" required>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Tip</label>
            <select name="tip" id="tip_select" class="w-full border rounded px-2 py-1" onchange="toggleTipNou()">
                <?php
                $categoriiDaune = $conn->query("SELECT nume FROM daune_categorii ORDER BY nume");
                while ($cat = $categoriiDaune->fetch_assoc()):
                ?>
                    <option value="<?= htmlspecialchars($cat['nume']) ?>" <?= (($_POST['tip'] ?? '') == $cat['nume']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cat['nume']) ?>
                    </option>
                <?php endwhile; ?>
                <option value="__new__" <?= (($_POST['tip'] ?? '') === '__new__') ? 'selected' : '' ?>>+ Categorie nouă...</option>
            </select>
            <input type="text" name="tip_nou" id="tip_nou" placeholder="Nume categorie nouă (ex: Amendă, Pierdere echipament)"
                   value="<?= htmlspecialchars($_POST['tip_nou'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1 mt-2 <?= (($_POST['tip'] ?? '') === '__new__') ? '' : 'hidden' ?>">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Sumă fără TVA</label>
            <input type="number" step="0.01" name="suma" id="suma" class="w-full border rounded px-2 py-1"
                   value="<?= htmlspecialchars($_POST['suma'] ?? '') ?>" oninput="recalcTva()">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Status</label>
            <select name="status" class="w-full border rounded px-2 py-1">
                <option value="nerezolvat">Nerezolvat</option>
                <option value="rezolvat">Rezolvat</option>
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="block text-xs font-semibold mb-1">Descriere</label>
            <textarea name="descriere" rows="3" class="w-full border rounded px-2 py-1"><?= htmlspecialchars($_POST['descriere'] ?? '') ?></textarea>
        </div>
    </div>

    <div class="border-t pt-3">
        <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
            <input type="checkbox" name="are_tva" id="are_tva" value="1"
                   <?= !empty($_POST['are_tva']) ? 'checked' : '' ?> onchange="recalcTva()">
            <span>Cu TVA
                <select name="tva_procent" id="tva_procent" onchange="recalcTva()" class="border rounded px-1 py-0.5 text-xs ml-1 font-normal">
                    <?php foreach([5,10,15,19,21] as $p): ?>
                    <option value="<?= $p ?>" <?= (($_POST['tva_procent'] ?? '21') == $p) ? 'selected' : '' ?>><?= $p ?>%</option>
                    <?php endforeach; ?>
                </select>
            </span>
        </label>
        <div class="grid grid-cols-2 gap-3 mt-2">
            <div>
                <label class="block text-xs text-gray-500 mb-1">TVA</label>
                <input type="text" id="tva_display" class="w-full border rounded px-2 py-1 bg-gray-50 text-xs" readonly>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Total cu TVA</label>
                <input type="text" id="total_display" class="w-full border rounded px-2 py-1 bg-gray-50 text-xs" readonly>
            </div>
        </div>
    </div>

    <div class="flex gap-2">
        <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded text-sm hover:bg-green-700">
            Salvează
        </button>
        <a href="view.php?id=<?= $angajat_id ?>&tab=daune" class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
            Înapoi
        </a>
    </div>
</form>

<script>
function toggleTipNou() {
    var sel = document.getElementById('tip_select');
    var inp = document.getElementById('tip_nou');
    if (sel.value === '__new__') {
        inp.classList.remove('hidden');
        inp.focus();
    } else {
        inp.classList.add('hidden');
    }
}

function recalcTva() {
    var areTva = document.getElementById('are_tva').checked;
    var suma = parseFloat(document.getElementById('suma').value || '0') || 0;
    var tvaP = areTva ? parseFloat(document.getElementById('tva_procent').value || '21') : 0;
    var tva = areTva ? Math.round(suma * tvaP) / 100 : 0;
    var total = suma + tva;
    document.getElementById('tva_display').value = areTva ? tva.toFixed(2) + ' lei' : '-';
    document.getElementById('total_display').value = areTva ? total.toFixed(2) + ' lei' : '-';
}
recalcTva();
</script>

<?php include "../../layout/footer.php"; ?>