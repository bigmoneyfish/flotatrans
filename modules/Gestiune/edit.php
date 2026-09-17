<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$id = $_GET['id'] ?? 0;

// Preluăm obiectul
$stmt = $conn->prepare("SELECT * FROM obiecte_gestiune WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$obiect = $stmt->get_result()->fetch_assoc();

if (!$obiect) {
    die("Obiectul nu există.");
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nume = trim($_POST['nume']);
    $pret_nou = floatval(str_replace(',', '.', $_POST['pret']));
    $timp_exec = intval($_POST['timp_exec_min']);
    $manopera = floatval(str_replace(',', '.', $_POST['manopera']));
    $unitate = trim($_POST['unitate']);

    if (!$nume) $errors[] = "Numele obiectului este obligatoriu.";
    if ($pret_nou <= 0) $errors[] = "Introduceți preț valid.";
    if ($unitate == "") $unitate = "buc";

    if (empty($errors)) {

        // Dacă prețul s-a schimbat → salvăm în istoric
        if ($pret_nou != $obiect['pret_curent']) {
            $conn->query("
                INSERT INTO obiecte_gestiune_preturi (obiect_id, pret)
                VALUES ($id, $pret_nou)
            ");
        }

        // Actualizare obiect
        $stmt = $conn->prepare("
            UPDATE obiecte_gestiune 
            SET nume=?, pret_curent=?, timp_exec_min=?, manopera=?, unitate=?
            WHERE id=?
        ");

        $stmt->bind_param(
            "sddssi",
            $nume,
            $pret_nou,
            $timp_exec,
            $manopera,
            $unitate,
            $id
        );

        $stmt->execute();

        addLog($conn, "Obiect gestiune editat", "ID: $id, nume: $nume");

        header("Location: /flotatrans/Gestiune/index?updated=1");
        exit();
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Editare obiect</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Editare obiect</h1>

<?php if ($errors): ?>
<div class="bg-red-200 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST" class="space-y-4">

    <div>
        <label>Nume obiect</label>
        <input type="text" name="nume" class="w-full p-2 border rounded"
               value="<?= htmlspecialchars($obiect['nume']) ?>" required>
    </div>

    <div>
        <label>Preț curent (lei)</label>
        <input type="number" step="0.01" name="pret" class="w-full p-2 border rounded"
               value="<?= $obiect['pret_curent'] ?>" required>
    </div>

    <div>
        <label>Manoperă inclusă (lei)</label>
        <input type="number" step="0.01" name="manopera" class="w-full p-2 border rounded"
               value="<?= $obiect['manopera'] ?>">
    </div>

    <div>
        <label>Timp execuție (minute)</label>
        <input type="number" name="timp_exec_min" class="w-full p-2 border rounded"
               value="<?= $obiect['timp_exec_min'] ?>">
    </div>

    <div>
        <label>Unitate măsură</label>
        <input type="text" name="unitate" class="w-full p-2 border rounded"
               value="<?= $obiect['unitate'] ?>">
    </div>

    <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Salvează modificările
    </button>

</form>

</div>

</body>
</html>
