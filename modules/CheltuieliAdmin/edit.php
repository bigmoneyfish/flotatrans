<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("SELECT * FROM cheltuieli_admin WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$ch = $stmt->get_result()->fetch_assoc();

if (!$ch) {
    die("Cheltuiala nu exista.");
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $categorie = trim($_POST['categorie']);
    $descriere = trim($_POST['descriere']);
    $valoare   = floatval($_POST['valoare'] ?? 0);
    $data      = $_POST['data_cheltuiala'];
    $recurent  = isset($_POST['recurent']) ? "1" : "0";
    $zi_recurenta = $_POST['zi_recurenta'] ?: null;

    if (!$categorie) $errors[] = "Categoria este obligatorie.";
    if (!$valoare)   $errors[] = "Valoarea trebuie completata.";
    if (!$data)      $errors[] = "Data este obligatorie.";

    if (empty($errors)) {

        $are_tva   = isset($_POST['are_tva']) ? 1 : 0;

        $tva_procent = $are_tva ? (float)($_POST['tva_procent'] ?? 21) : 0.0;
        $tva_val   = $are_tva ? round($valoare * $tva_procent / 100, 2) : 0.0;
        $total_tva = round($valoare + $tva_val, 2);

        $chkTva = $conn->query("SHOW COLUMNS FROM cheltuieli_admin LIKE 'are_tva'");
        if ($chkTva && $chkTva->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE cheltuieli_admin SET categorie=?, descriere=?, valoare=?, data_cheltuiala=?, recurent=?, zi_recurenta=?, are_tva=?, tva_valoare=?, valoare_cu_tva=? WHERE id=?");
            $stmt->bind_param("ssdssiiddi", $categorie, $descriere, $valoare, $data, $recurent, $zi_recurenta, $are_tva, $tva_val, $total_tva, $id);
        } else {
            $stmt = $conn->prepare("UPDATE cheltuieli_admin SET categorie=?, descriere=?, valoare=?, data_cheltuiala=?, recurent=?, zi_recurenta=? WHERE id=?");
            $stmt->bind_param("ssdssii", $categorie, $descriere, $valoare, $data, $recurent, $zi_recurenta, $id);
        }
        $stmt->execute();
        addLog($conn, 'Cheltuiala administrativa editata', "ID: $id, Categorie: $categorie, Valoare: $valoare");

        header("Location: /flotatrans/CheltuieliAdmin/list?updated=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Editeaza Cheltuiala</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Editeaza Cheltuiala Administrativa</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">

    <label class="font-semibold">Categorie</label>
    <input type="text" name="categorie"
           value="<?php echo htmlspecialchars($ch['categorie']); ?>"
           class="w-full p-2 border rounded mb-4" required>

    <label class="font-semibold">Descriere</label>
    <textarea name="descriere" class="w-full p-2 border rounded mb-4"><?php echo htmlspecialchars($ch['descriere']); ?></textarea>

    <label class="font-semibold">Valoare (fara TVA)</label>
    <input type="number" step="0.01" name="valoare" id="valoare"
           value="<?php echo htmlspecialchars($ch['valoare']); ?>"
           oninput="recalcTva()" class="w-full p-2 border rounded mb-4" required>

    <label class="font-semibold">Data cheltuielii</label>
    <input type="date" name="data_cheltuiala"
           value="<?php echo htmlspecialchars($ch['data_cheltuiala']); ?>"
           class="w-full p-2 border rounded mb-4" required>

    <label class="flex items-center gap-2 mb-4">
        <input type="checkbox" name="recurent" class="w-4 h-4"
               <?php echo $ch['recurent'] == "1" ? "checked" : ""; ?>>
        Cheltuiala recurenta (luna de luna)
    </label>

    <label class="font-semibold">Zi recurenta (1-28)</label>
    <input type="number" name="zi_recurenta" min="1" max="28"
           value="<?php echo htmlspecialchars($ch['zi_recurenta']); ?>"
           class="w-full p-2 border rounded mb-4">

    <!-- TVA -->
    <div class="border rounded p-4 mb-4 bg-gray-50">
        <label class="flex items-center gap-2 font-semibold mb-3 cursor-pointer">
            <input type="checkbox" name="are_tva" id="are_tva" onchange="recalcTva()"
                   <?php echo !empty($ch['are_tva']) ? 'checked' : ''; ?>>
            Cu TVA
            <select name="tva_procent" id="tva_procent" onchange="recalcTva()" class="border rounded px-1 py-0.5 text-xs ml-2 font-normal"><option value="5">5%</option><option value="10">10%</option><option value="15">15%</option><option value="19">19%</option><option value="21" selected>21%</option></select>
        </label>
        <div class="grid grid-cols-3 gap-3 text-sm">
            <div class="bg-white border rounded p-2 text-center">
                <div class="text-gray-500 text-xs mb-1">Total fara TVA</div>
                <div id="prev_fara" class="font-bold">0.00 Lei</div>
            </div>
            <div class="bg-white border rounded p-2 text-center">
                <div class="text-gray-500 text-xs mb-1">TVA</div>
                <div id="prev_tva" class="font-bold text-orange-600">0.00 Lei</div>
            </div>
            <div class="bg-white border rounded p-2 text-center">
                <div class="text-gray-500 text-xs mb-1">Total cu TVA</div>
                <div id="prev_total" class="font-bold text-green-700">0.00 Lei</div>
            </div>
        </div>
        <input type="hidden" name="tva_valoare" id="hid_tva" value="<?php echo $ch['tva_valoare'] ?? 0; ?>">
        <input type="hidden" name="valoare_cu_tva" id="hid_total" value="<?php echo $ch['valoare_cu_tva'] ?? 0; ?>">
    </div>

    <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Actualizeaza
    </button>

</form>

</div>

<script>
function recalcTva() {
    var valoare = parseFloat(document.getElementById('valoare').value) || 0;
    var areTva  = document.getElementById('are_tva').checked;
    var tvaP = areTva ? parseFloat(document.getElementById('tva_procent')?.value || '21') : 0;
    var tva     = areTva ? Math.round(valoare * tvaP) / 100 : 0;
    var total   = Math.round((valoare + tva) * 100) / 100;

    document.getElementById('prev_fara').textContent  = valoare.toFixed(2) + ' Lei';
    document.getElementById('prev_tva').textContent   = tva.toFixed(2) + ' Lei';
    document.getElementById('prev_total').textContent = total.toFixed(2) + ' Lei';
    document.getElementById('hid_tva').value   = tva.toFixed(2);
    document.getElementById('hid_total').value = total.toFixed(2);
}
document.addEventListener('DOMContentLoaded', recalcTva);
</script>
</body>
</html>
