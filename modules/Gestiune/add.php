<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin"); // doar admin poate crea obiecte

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nume = trim($_POST['nume']);
    $pret = floatval(str_replace(',', '.', $_POST['pret']));
    $timp_exec = intval($_POST['timp_exec_min']);
    $manopera = floatval(str_replace(',', '.', $_POST['manopera']));
    $unitate = trim($_POST['unitate']);
    $stoc_initial = intval($_POST['stoc_initial']);

    if (!$nume) $errors[] = "Numele obiectului este obligatoriu.";
    if ($pret <= 0) $errors[] = "Introduceți prețul de achiziție.";
    if ($unitate == "") $unitate = "buc";

    if (empty($errors)) {

        // introducere obiect
        $stmt = $conn->prepare("
            INSERT INTO obiecte_gestiune 
            (nume, pret_curent, timp_exec_min, manopera, unitate, stoc_curent) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param("sddssi", 
            $nume, 
            $pret, 
            $timp_exec, 
            $manopera, 
            $unitate, 
            $stoc_initial
        );

        $stmt->execute();
        $newId = $stmt->insert_id;

        // salvează istoric preț
        $conn->query("
            INSERT INTO obiecte_gestiune_preturi (obiect_id, pret)
            VALUES ($newId, $pret)
        ");

        // dacă stocul inițial > 0 → mișcare intrare
        if ($stoc_initial > 0) {
            $uid = $_SESSION['user']['id'];

            $conn->query("
                INSERT INTO obiecte_gestiune_miscari 
                (obiect_id, tip, cantitate, user_id)
                VALUES ($newId, 'intrare', $stoc_initial, $uid)
            ");
        }

        addLog($conn, "Obiect gestiune adăugat", "Nume: $nume");

        header("Location: /flotatrans/Gestiune/index?created=1");
        exit();
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Adaugă obiect</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Adaugă obiect în gestiune</h1>

<?php if ($errors): ?>
<div class="bg-red-200 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST" class="space-y-4">

    <div>
        <label>Nume obiect</label>
        <input type="text" name="nume" class="w-full p-2 border rounded" required>
    </div>

    <div>
        <label>Preț curent (lei)</label>
        <input type="number" step="0.01" name="pret" class="w-full p-2 border rounded" required>
    </div>

    <div>
        <label>Manoperă inclusă (lei)</label>
        <input type="number" step="0.01" name="manopera" class="w-full p-2 border rounded" value="0">
    </div>

    <div>
        <label>Timp execuție (minute)</label>
        <input type="number" name="timp_exec_min" class="w-full p-2 border rounded" value="0">
    </div>

    <div>
        <label>Unitate măsură (ex: buc, litru, set)</label>
        <input type="text" name="unitate" class="w-full p-2 border rounded" value="buc">
    </div>

    <div>
        <label>Stoc inițial</label>
        <input type="number" name="stoc_initial" class="w-full p-2 border rounded" value="0">
    </div>

    <button class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
        Salvează obiectul
    </button>

</form>

</div>

</body>
</html>
