<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$role = $_SESSION['user']['role'];
if (!in_array($role, ['admin', 'user', 'secretara', 'mecanic'])) {
    header("Location: /flotatrans/");
    exit();
}

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("SELECT * FROM intretinere_remorci WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$int = $stmt->get_result()->fetch_assoc();

if (!$int) {
    die("Înregistrarea nu există.");
}

$remorci = $conn->query("SELECT id, numar_inmatriculare FROM remorci ORDER BY numar_inmatriculare");

$categorii = [
    'ulei'       => 'Ulei motor',
    'ulei_cutie' => 'Ulei cutie',
    'discuri'    => 'Discuri frână',
    'placute'    => 'Plăcuțe frână',
    'anvelope'   => 'Anvelope',
];

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $remorca_id  = $_POST['remorca_id'] ?? null;
    $categorie   = $_POST['categorie'] ?? null;
    $km_actuali  = (int)($_POST['km_actuali'] ?? 0);
    $km_urmator  = (int)($_POST['km_urmator_revizie'] ?? 0);
    $data_ult    = $_POST['data_ultima_revizie'] ?? null;
    $data_next   = $_POST['data_urmatoare_revizie'] ?? null;
    $observatii  = trim($_POST['observatii'] ?? "");

    if (!$remorca_id)  $errors[] = "Selectează remorca.";
    if (!$categorie)   $errors[] = "Selectează categoria.";
    if (!$km_actuali)  $errors[] = "Introdu kilometrii la care s-a efectuat lucrarea.";
    if (!$km_urmator)  $errors[] = "Introdu kilometrii pentru următoarea revizie.";
    if (!$data_ult)    $errors[] = "Selectează data ultimei revizii.";
    if (!$data_next)   $errors[] = "Selectează data următoarei revizii.";

    if (empty($errors)) {

        $stmt = $conn->prepare("
            UPDATE intretinere_remorci
            SET remorca_id=?, categorie=?, km_actuali=?, km_urmator_revizie=?, 
                data_ultima_revizie=?, data_urmatoare_revizie=?, observatii=?
            WHERE id=?
        ");

        $stmt->bind_param(
            "isiisssi",
            $remorca_id,
            $categorie,
            $km_actuali,
            $km_urmator,
            $data_ult,
            $data_next,
            $observatii,
            $id
        );

        $stmt->execute();

        addLog($conn, "Intretinere remorci modificata",
            "ID: $id, Remorca: $remorca_id, Categorie: $categorie, Km lucrare: $km_actuali");

        header("Location: /flotatrans/IntretinereRemorci/list?updated=1");
        exit();
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Editează Întreținere Remorcă</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

    <h1 class="text-2xl font-bold mb-6">Editează întreținere remorcă</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label class="font-semibold">Remorcă</label>
        <select name="remorca_id" class="w-full p-2 border rounded mb-4" required>
            <option value="">-- selectează --</option>
            <?php while ($r = $remorci->fetch_assoc()): ?>
                <option value="<?= $r['id'] ?>" 
                    <?= $int['remorca_id'] == $r['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($r['numar_inmatriculare']) ?>
                </option>
            <?php endwhile; ?>
        </select>

        <label class="font-semibold">Categorie</label>
        <select name="categorie" class="w-full p-2 border rounded mb-4" required>
            <option value="">-- selectează --</option>
            <?php foreach ($categorii as $val => $label): ?>
                <option value="<?= $val ?>" 
                    <?= ($int['categorie'] == $val) ? 'selected' : '' ?>>
                    <?= $label ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label class="font-semibold">Km la care s-a efectuat lucrarea</label>
        <input type="number" name="km_actuali" class="w-full p-2 border rounded mb-4" 
               value="<?= htmlspecialchars($int['km_actuali']) ?>">

        <label class="font-semibold">Km următoare revizie</label>
        <input type="number" name="km_urmator_revizie" class="w-full p-2 border rounded mb-4"
               value="<?= htmlspecialchars($int['km_urmator_revizie']) ?>">

        <label class="font-semibold">Data ultimei revizii</label>
        <input type="date" name="data_ultima_revizie" class="w-full p-2 border rounded mb-4"
               value="<?= htmlspecialchars($int['data_ultima_revizie']) ?>">

        <label class="font-semibold">Data următoarei revizii</label>
        <input type="date" name="data_urmatoare_revizie" class="w-full p-2 border rounded mb-4"
               value="<?= htmlspecialchars($int['data_urmatoare_revizie']) ?>">

        <label class="font-semibold">Observații</label>
        <textarea name="observatii" class="w-full p-2 border rounded mb-4" rows="3"><?= htmlspecialchars($int['observatii']) ?></textarea>

        <div class="flex gap-3">
            <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                Salvează modificările
            </button>
            <a href="/flotatrans/IntretinereRemorci/list" class="bg-gray-400 text-white px-4 py-2 rounded hover:bg-gray-500">
                Anulează
            </a>
        </div>

    </form>

</div>
</body>
</html>
