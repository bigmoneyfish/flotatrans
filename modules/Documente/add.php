<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$masini = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");
$remorci = $conn->query("SELECT id, numar_inmatriculare FROM remorci ORDER BY numar_inmatriculare");

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $tip = trim($_POST['tip']);
    $nr = trim($_POST['numar_document']);
    $emitent = trim($_POST['emitent']);
    $valoare = floatval($_POST['valoare'] ?? 0);
    $inceput = $_POST['data_inceput'] ?: null;
    $expirare = $_POST['data_expirare'] ?: null;
    $masina = $_POST['masina_id'] ?: null;
    $remorca = $_POST['remorca_id'] ?: null;

    if (!$tip) $errors[] = "Tipul documentului este obligatoriu.";
    if (!$inceput) $errors[] = "Data de inceput este obligatorie (necesara pentru amortizarea pe perioada in dashboardul financiar).";
    if (!$expirare) $errors[] = "Data de expirare este obligatorie.";
    if ($masina && $remorca) $errors[] = "Selecteaza fie o masina, fie o remorca - nu ambele.";

    if (empty($errors)) {

        $are_tva   = isset($_POST['are_tva']) ? 1 : 0;

        $tva_procent = $are_tva ? (float)($_POST['tva_procent'] ?? 21) : 0.0;
        $tva_val   = $are_tva ? round($valoare * $tva_procent / 100, 2) : 0.0;
        $total_tva = round($valoare + $tva_val, 2);

        $chkTva = $conn->query("SHOW COLUMNS FROM documente LIKE 'are_tva'");
        if ($chkTva && $chkTva->num_rows > 0) {
            $stmt = $conn->prepare("INSERT INTO documente (tip, numar_document, emitent, valoare, data_inceput, data_expirare, masina_id, remorca_id, are_tva, tva_valoare, valoare_cu_tva) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("sssdssiiidd", $tip, $nr, $emitent, $valoare, $inceput, $expirare, $masina, $remorca, $are_tva, $tva_val, $total_tva);
        } else {
            $stmt = $conn->prepare("INSERT INTO documente (tip, numar_document, emitent, valoare, data_inceput, data_expirare, masina_id, remorca_id) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->bind_param("sssdssii", $tip, $nr, $emitent, $valoare, $inceput, $expirare, $masina, $remorca);
        }
        $stmt->execute();
        $id = $conn->insert_id;

        $target = $masina ? "Masina ID $masina" : ($remorca ? "Remorca ID $remorca" : "Fara asociere");
        addLog($conn, "Document adaugat",
            "ID: $id, Tip: $tip, Nr: $nr, Emitent: $emitent, Valoare: $valoare, Expira: $expirare, Asociat: $target"
        );

        header("Location: /flotatrans/Documente/list?success=1");
        exit();
    }
}
?>


<!DOCTYPE html>
<html>
<head>
    <title>Adauga document</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Adauga document</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label class="font-semibold">Tip document</label>
        <select name="tip" class="w-full p-2 border rounded mb-4" required>
            <option value="">-- selecteaza --</option>
            <option value="rca">RCA</option>
            <option value="itp">ITP</option>
            <option value="casco">CASCO</option>
            <option value="impozit">Impozit</option>
            <option value="rovinieta">Rovinieta</option>
            <option value="taxa_drum">Taxa drum</option>
            <option value="leasing">Leasing</option>
            <option value="chirie">Chirie</option>
            <option value="tahograf">Verificare Tahograf</option>
            <option value="card_tahograf">Card Tahograf</option>
            <option value="motorina">Motorina</option>
            <option value="adblue">Adblue</option>
            <option value="bon_spalare">Bon Spalare</option>
        </select>

        <label class="font-semibold">Masina (optional)</label>
        <select name="masina_id" class="w-full p-2 border rounded mb-4">
            <option value="">-- niciuna --</option>
            <?php while ($m = $masini->fetch_assoc()): ?>
                <option value="<?php echo $m['id']; ?>">
                    Camion: <?php echo $m['numar_inmatriculare']; ?>
                </option>
            <?php endwhile; ?>
        </select>

        <label class="font-semibold">Remorca (optional)</label>
        <select name="remorca_id" class="w-full p-2 border rounded mb-4">
            <option value="">-- niciuna --</option>
            <?php while ($r = $remorci->fetch_assoc()): ?>
                <option value="<?php echo $r['id']; ?>">
                    Remorca: <?php echo $r['numar_inmatriculare']; ?>
                </option>
            <?php endwhile; ?>
        </select>

        <label class="font-semibold">Numar document</label>
        <input type="text" name="numar_document" class="w-full p-2 border rounded mb-4">

        <label class="font-semibold">Emitent</label>
        <input type="text" name="emitent" class="w-full p-2 border rounded mb-4">

        <label class="font-semibold">Valoare (fara TVA)</label>
        <input type="number" step="0.01" name="valoare" id="valoare"
               oninput="recalcTva()" class="w-full p-2 border rounded mb-4">

        <label class="font-semibold">Data inceput *</label>
        <input type="date" name="data_inceput" class="w-full p-2 border rounded mb-4" required>

        <label class="font-semibold">Data expirare *</label>
        <input type="date" name="data_expirare" class="w-full p-2 border rounded mb-4" required>

        <!-- TVA -->
        <div class="border rounded p-4 mb-4 bg-gray-50">
            <label class="flex items-center gap-2 font-semibold mb-3 cursor-pointer">
                <input type="checkbox" name="are_tva" id="are_tva" onchange="recalcTva()">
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
            <input type="hidden" name="tva_valoare" id="hid_tva" value="0">
            <input type="hidden" name="valoare_cu_tva" id="hid_total" value="0">
        </div>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Salveaza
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
</script>
</body>
</html>

