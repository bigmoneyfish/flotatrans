<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$id = $_GET['id'] ?? 0;

// Preluăm devizul
$sql = "
    SELECT d.*, 
           m.numar_inmatriculare AS camion_nr,
           r.numar_inmatriculare AS remorca_nr
    FROM devize d
    LEFT JOIN masini m ON d.masina_id = m.id
    LEFT JOIN remorci r ON d.remorca_id = r.id
    WHERE d.id = $id
    LIMIT 1
";

$deviz = $conn->query($sql)->fetch_assoc();
if (!$deviz) die("Devizul nu există.");

// Preluăm vehiculele
$camioane = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");
$remorci  = $conn->query("SELECT id, numar_inmatriculare FROM remorci ORDER BY numar_inmatriculare");

// Preluăm liniile existente ale devizului
$linii = $conn->query("SELECT * FROM deviz_linii WHERE deviz_id = $id ORDER BY nr ASC");

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Date deviz
    $client = $_POST['client'];
    $client_adresa = $_POST['client_adresa'];
    $client_judet = $_POST['client_judet'];

    $data = $_POST['data'];
    $masina_id = $_POST['masina_id'] ?: null;
    $remorca_id = $_POST['remorca_id'] ?: null;

    $lucrari_solicitate = $_POST['lucrari_solicitate'];
    $lucrari_propuse = $_POST['lucrari_propuse'];
    $piese_client = $_POST['piese_client'];

    $avans = floatval($_POST['avans']);

    // Validări
    if (!$client) $errors[] = "Clientul este obligatoriu.";
    if (!$data)   $errors[] = "Data devizului este obligatorie.";

    // Liniile devizului
    $nr = $_POST['nr'] ?? [];
    $denumire = $_POST['denumire'] ?? [];
    $buc = $_POST['buc'] ?? [];
    $pret_unitar = $_POST['pret_unitar'] ?? [];
    $valoare_piese = $_POST['valoare_piese'] ?? [];
    $manopera = $_POST['manopera'] ?? [];
    $total = $_POST['total'] ?? [];

    $total_general = 0;

    for ($i = 0; $i < count($nr); $i++) {
        $total_general += floatval($total[$i]);
    }

    if (empty($errors)) {

        // Update deviz
        $stmt = $conn->prepare("
            UPDATE devize SET
            client=?, client_adresa=?, client_judet=?, data=?, 
            masina_id=?, remorca_id=?, lucrari_solicitate=?, lucrari_propuse=?, 
            piese_client=?, avans=?, total_general=?
            WHERE id=?
        ");

        $stmt->bind_param(
            "ssssissssddi",
            $client,
            $client_adresa,
            $client_judet,
            $data,
            $masina_id,
            $remorca_id,
            $lucrari_solicitate,
            $lucrari_propuse,
            $piese_client,
            $avans,
            $total_general,
            $id
        );

        $stmt->execute();

        // Ștergem liniile vechi
        $conn->query("DELETE FROM deviz_linii WHERE deviz_id = $id");

        // Inserăm liniile noi
        for ($i = 0; $i < count($nr); $i++) {

            if (trim($denumire[$i]) === "") continue;

            $stmtL = $conn->prepare("
                INSERT INTO deviz_linii 
                (deviz_id, nr, denumire, buc, pret_unitar, valoare_piese, manopera, total)
                VALUES (?,?,?,?,?,?,?,?)
            ");

            $stmtL->bind_param(
                "iissdddd",
                $id,
                $nr[$i],
                $denumire[$i],
                $buc[$i],
                $pret_unitar[$i],
                $valoare_piese[$i],
                $manopera[$i],
                $total[$i]
            );

            $stmtL->execute();
        }

        header("Location: /flotatrans/Devize/view?id=" . $id);
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Editare Deviz</title>
    <script src="https://cdn.tailwindcss.com"></script>

    <script>
    function recalc(index) {
        let buc = parseFloat(document.getElementById("buc_"+index).value) || 0;
        let pret = parseFloat(document.getElementById("pret_"+index).value) || 0;
        let manop = parseFloat(document.getElementById("manop_"+index).value) || 0;
        let val_piese = buc * pret;
        let total = val_piese + manop;

        document.getElementById("val_piese_"+index).value = val_piese.toFixed(2);
        document.getElementById("total_"+index).value = total.toFixed(2);
    }

    let lineIndex = <?= $linii->num_rows ?>;

    function addLine() {
        let table = document.getElementById("tabel_linii");
        let row = document.createElement("tr");

        row.innerHTML = `
            <td><input name="nr[]" class="p-1 border w-12" value="${lineIndex+1}"></td>
            <td><input name="denumire[]" class="p-1 border w-full"></td>
            <td><input id="buc_${lineIndex}" name="buc[]" oninput="recalc(${lineIndex})" class="p-1 border w-16"></td>
            <td><input id="pret_${lineIndex}" name="pret_unitar[]" oninput="recalc(${lineIndex})" class="p-1 border w-24"></td>
            <td><input id="val_piese_${lineIndex}" name="valoare_piese[]" class="p-1 border w-24"></td>
            <td><input id="manop_${lineIndex}" name="manopera[]" oninput="recalc(${lineIndex})" class="p-1 border w-24"></td>
            <td><input id="total_${lineIndex}" name="total[]" class="p-1 border w-24"></td>
        `;
        table.appendChild(row);

        lineIndex++;
    }
    </script>

</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-4xl bg-white p-8 rounded shadow">

<h1 class="text-3xl font-bold mb-6">Editare Deviz #<?= $deviz['numar_deviz'] ?></h1>

<?php if ($errors): ?>
<div class="bg-red-200 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">

<!-- CLIENT -->
<h2 class="font-bold text-lg mb-3">Client</h2>

<input type="text" name="client" class="w-full p-2 border rounded mb-4" value="<?= $deviz['client'] ?>" placeholder="Nume client">

<input type="text" name="client_adresa" class="w-full p-2 border rounded mb-4" value="<?= $deviz['client_adresa'] ?>" placeholder="Adresă">

<input type="text" name="client_judet" class="w-full p-2 border rounded mb-4" value="<?= $deviz['client_judet'] ?>" placeholder="Județ">

<!-- DATA -->
<label class="font-semibold">Data devizului</label>
<input type="date" name="data" class="w-full p-2 border rounded mb-4" value="<?= $deviz['data'] ?>">

<hr class="my-6">

<!-- VEHICULE -->
<h2 class="font-bold text-lg mb-3">Vehicul</h2>

<select name="masina_id" class="w-full p-2 border rounded mb-4">
    <option value="">Fără</option>
    <?php while ($m = $camioane->fetch_assoc()): ?>
        <option value="<?= $m['id'] ?>" <?= $deviz['masina_id']==$m['id']?'selected':'' ?>>
            <?= $m['numar_inmatriculare'] ?>
        </option>
    <?php endwhile; ?>
</select>

<select name="remorca_id" class="w-full p-2 border rounded mb-4">
    <option value="">Fără</option>
    <?php while ($r = $remorci->fetch_assoc()): ?>
        <option value="<?= $r['id'] ?>" <?= $deviz['remorca_id']==$r['id']?'selected':'' ?>>
            <?= $r['numar_inmatriculare'] ?>
        </option>
    <?php endwhile; ?>
</select>

<hr class="my-6">

<!-- LUCRĂRI -->
<h2 class="font-bold text-lg mb-3">Lucrări solicitate</h2>
<textarea name="lucrari_solicitate" class="w-full p-2 border rounded mb-4"><?= $deviz['lucrari_solicitate'] ?></textarea>

<h2 class="font-bold text-lg mb-3">Lucrări propuse</h2>
<textarea name="lucrari_propuse" class="w-full p-2 border rounded mb-4"><?= $deviz['lucrari_propuse'] ?></textarea>

<h2 class="font-bold text-lg mb-3">Piese furnizate de client</h2>
<textarea name="piese_client" class="w-full p-2 border rounded mb-4"><?= $deviz['piese_client'] ?></textarea>

<hr class="my-6">

<!-- TABEL LINII DEVIZ -->
<h2 class="font-bold text-lg mb-3">Linii deviz</h2>

<div class="overflow-x-auto">
<table class="w-full text-sm border">
    <thead class="bg-gray-200">
        <tr>
            <th class="p-2 border w-12">Nr</th>
            <th class="p-2 border">Denumire</th>
            <th class="p-2 border w-16">Buc</th>
            <th class="p-2 border w-24">Preț</th>
            <th class="p-2 border w-24">Val. piese</th>
            <th class="p-2 border w-24">Manoperă</th>
            <th class="p-2 border w-24">Total</th>
        </tr>
    </thead>

    <tbody id="tabel_linii">
    <?php
    $i=0;
    while ($l = $linii->fetch_assoc()):
    ?>
        <tr>
            <td><input name="nr[]" value="<?= $l['nr'] ?>" class="p-1 border w-12"></td>
            <td><input name="denumire[]" value="<?= htmlspecialchars($l['denumire']) ?>" class="p-1 border w-full"></td>
            <td><input id="buc_<?= $i ?>" name="buc[]" value="<?= $l['buc'] ?>" oninput="recalc(<?= $i ?>)" class="p-1 border w-16"></td>
            <td><input id="pret_<?= $i ?>" name="pret_unitar[]" value="<?= $l['pret_unitar'] ?>" oninput="recalc(<?= $i ?>)" class="p-1 border w-24"></td>
            <td><input id="val_piese_<?= $i ?>" name="valoare_piese[]" value="<?= $l['valoare_piese'] ?>" class="p-1 border w-24"></td>
            <td><input id="manop_<?= $i ?>" name="manopera[]" value="<?= $l['manopera'] ?>" oninput="recalc(<?= $i ?>)" class="p-1 border w-24"></td>
            <td><input id="total_<?= $i ?>" name="total[]" value="<?= $l['total'] ?>" class="p-1 border w-24"></td>
        </tr>
    <?php
    $i++;
    endwhile;
    ?>
    </tbody>
</table>
</div>

<button type="button" onclick="addLine()" class="mt-3 bg-blue-600 text-white px-4 py-2 rounded">
    + Adaugă linie
</button>

<hr class="my-6">

<label class="font-semibold">Avans (lei)</label>
<input type="number" step="0.01" name="avans" value="<?= $deviz['avans'] ?>" class="w-full p-2 border rounded mb-4">

<button class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
    Salvează deviz
</button>

</form>

</div>

</body>
</html>
