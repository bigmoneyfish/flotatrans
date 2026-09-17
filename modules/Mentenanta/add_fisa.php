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

    $data            = $_POST['data'] ?? null;
    $data_amortizare = $_POST['data_amortizare'] ?: null;
    $descriere       = trim($_POST['descriere'] ?? "");
    $piese           = floatval($_POST['cost_piese'] ?? 0);
    $manopera        = floatval($_POST['cost_manopera'] ?? 0);

    $masina_id  = $_POST['masina_id'] ?: null;
    $remorca_id = $_POST['remorca_id'] ?: null;

    if (!$data) $errors[] = "Selecteaza data.";
    if (!$descriere) $errors[] = "Descrierea este obligatorie.";
    if ($masina_id && $remorca_id) $errors[] = "Alege fie o masina, fie o remorca, nu ambele.";

    if (empty($errors)) {

        $are_tva   = isset($_POST['are_tva']) ? 1 : 0;

        $tva_procent = $are_tva ? (float)($_POST['tva_procent'] ?? 21) : 0.0;
        $baza_calc = round($piese + $manopera, 2);
        $tva_val   = $are_tva ? round($baza_calc * $tva_procent / 100, 2) : 0.0;
        $total_tva = round($baza_calc + $tva_val, 2);

        $chkTva = $conn->query("SHOW COLUMNS FROM mentenanta LIKE 'are_tva'");
        if ($chkTva && $chkTva->num_rows > 0) {
            $stmt = $conn->prepare("INSERT INTO mentenanta (masina_id, remorca_id, data, data_amortizare, descriere, cost_piese, cost_manopera, introdus_de, are_tva, tva_valoare, total_cu_tva) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("iisssddiidd", $masina_id, $remorca_id, $data, $data_amortizare, $descriere, $piese, $manopera, $_SESSION['user']['id'], $are_tva, $tva_val, $total_tva);
        } else {
            $stmt = $conn->prepare("INSERT INTO mentenanta (masina_id, remorca_id, data, data_amortizare, descriere, cost_piese, cost_manopera, introdus_de) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->bind_param("iisssddii", $masina_id, $remorca_id, $data, $data_amortizare, $descriere, $piese, $manopera, $_SESSION['user']['id']);
        }
        $stmt->execute();
        $id = $conn->insert_id;

        $vehicul = $masina_id
            ? "Camion ID $masina_id"
            : ($remorca_id ? "Remorca ID $remorca_id" : "Fara vehicul");

        addLog(
            $conn,
            "Fisa mentenanta adaugata",
            "ID: $id, Vehicul: $vehicul, Cost total: ".($piese+$manopera)
        );

        header("Location: /flotatrans/Mentenanta/list_fise?success=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Adauga Fisa Mentenanta</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Adauga fisa mentenanta</h1>

<?php if ($errors): ?>
    <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
        <?php foreach ($errors as $e) echo "• $e<br>"; ?>
    </div>
<?php endif; ?>

<form method="POST">

    <label class="font-semibold">Data interventiei</label>
    <input type="date" name="data" class="w-full p-2 border rounded mb-4" required>

    <label class="font-semibold">Masina (optional)</label>
    <select name="masina_id" class="w-full p-2 border rounded mb-4">
        <option value="">-- niciuna --</option>
        <?php while ($m = $masini->fetch_assoc()): ?>
            <option value="<?php echo $m['id']; ?>">Camion: <?php echo $m['numar_inmatriculare']; ?></option>
        <?php endwhile; ?>
    </select>

    <label class="font-semibold">Remorca (optional)</label>
    <select name="remorca_id" class="w-full p-2 border rounded mb-4">
        <option value="">-- niciuna --</option>
        <?php while ($r = $remorci->fetch_assoc()): ?>
            <option value="<?php echo $r['id']; ?>">Remorca: <?php echo $r['numar_inmatriculare']; ?></option>
        <?php endwhile; ?>
    </select>

    <label class="font-semibold">Descriere interventie</label>
    <textarea name="descriere" class="w-full p-2 border rounded mb-4" rows="4" required></textarea>

    <label class="font-semibold">Cost piese</label>
    <input type="number" step="0.01" name="cost_piese" id="cost_piese"
           oninput="recalcTva()" class="w-full p-2 border rounded mb-4">

    <label class="font-semibold">Cost manopera</label>
    <input type="number" step="0.01" name="cost_manopera" id="cost_manopera"
           oninput="recalcTva()" class="w-full p-2 border rounded mb-4">

    <label class="font-semibold">Data amortizare interventie</label>
    <input type="date" name="data_amortizare" class="w-full p-2 border rounded mb-4">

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
        <input type="hidden" name="total_cu_tva" id="hid_total" value="0">
    </div>

    <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Salveaza fisa
    </button>

</form>

</div>

<script>
function recalcTva() {
    var piese    = parseFloat(document.getElementById('cost_piese').value) || 0;
    var manopera = parseFloat(document.getElementById('cost_manopera').value) || 0;
    var baza     = Math.round((piese + manopera) * 100) / 100;
    var areTva   = document.getElementById('are_tva').checked;
    var tvaP = areTva ? parseFloat(document.getElementById('tva_procent')?.value || '21') : 0;
    var tva      = areTva ? Math.round(baza * tvaP) / 100 : 0;
    var total    = Math.round((baza + tva) * 100) / 100;

    document.getElementById('prev_fara').textContent  = baza.toFixed(2) + ' Lei';
    document.getElementById('prev_tva').textContent   = tva.toFixed(2) + ' Lei';
    document.getElementById('prev_total').textContent = total.toFixed(2) + ' Lei';
    document.getElementById('hid_tva').value   = tva.toFixed(2);
    document.getElementById('hid_total').value = total.toFixed(2);
}
</script>
</body>
</html>
