<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$mentenanta_id = $_GET['id'] ?? 0;

// Preluăm mentenanța
$stmt = $conn->prepare("
    SELECT m.*, ms.numar_inmatriculare, ms.id AS masina_id
    FROM mentenanta m
    LEFT JOIN masini ms ON ms.id = m.masina_id
    WHERE m.id=?
    LIMIT 1
");
$stmt->bind_param("i", $mentenanta_id);
$stmt->execute();
$ment = $stmt->get_result()->fetch_assoc();

if (!$ment) {
    die("Fișa de mentenanță nu există.");
}

$masina_id = $ment['masina_id'];
$errors = [];

// Preluăm lista de obiecte
$obiecte = $conn->query("
    SELECT id, nume, stoc_curent, unitate 
    FROM obiecte_gestiune
    ORDER BY nume ASC
");

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $obiect_id = intval($_POST['obiect_id']);
    $cantitate = intval($_POST['cantitate']);
    $km = intval($_POST['km_masina']);

    // Verificăm stoc
    $st = $conn->query("SELECT stoc_curent FROM obiecte_gestiune WHERE id=$obiect_id")->fetch_assoc();
    $stoc = (int)$st['stoc_curent'];

    if ($cantitate <= 0) $errors[] = "Cantitatea trebuie să fie pozitivă.";
    if ($cantitate > $stoc) $errors[] = "Nu există suficient stoc! (stoc curent: $stoc)";

    if (empty($errors)) {

        $uid = $_SESSION['user']['id'];

        // 1. Inserăm mișcarea (ieșire)
        $stmt = $conn->prepare("
            INSERT INTO obiecte_gestiune_miscari
            (obiect_id, tip, cantitate, km_masina, masina_id, mentenanta_id, user_id)
            VALUES (?, 'iesire', ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("iiiiii", 
            $obiect_id, 
            $cantitate, 
            $km, 
            $masina_id, 
            $mentenanta_id, 
            $uid
        );
        $stmt->execute();

        // 2. Scădem stocul
        $conn->query("
            UPDATE obiecte_gestiune 
            SET stoc_curent = stoc_curent - $cantitate
            WHERE id = $obiect_id
        ");

        // Log
        addLog($conn, "Consum obiect gestiune", "Obiect ID: $obiect_id, Cantitate: $cantitate, Mentenanță ID: $mentenanta_id");

        header("Location: /flotatrans/Mentenanta/view?id=$mentenanta_id&consumed=1");
        exit();
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Consum obiect – Mentenanță</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Consum obiect – Mentenanță</h1>

<p class="mb-4 text-gray-700">
    <b>Mașină:</b> <?= htmlspecialchars($ment['numar_inmatriculare']) ?><br>
    <b>Mentenanță ID:</b> #<?= $mentenanta_id ?><br>
</p>

<?php if ($errors): ?>
<div class="bg-red-200 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST" class="space-y-4">

    <div>
        <label>Obiect consumat</label>
        <select name="obiect_id" class="w-full p-2 border rounded" required>
            <option value="">Selectează</option>

            <?php while ($o = $obiecte->fetch_assoc()): ?>
                <option value="<?= $o['id'] ?>">
                    <?= htmlspecialchars($o['nume']) ?> 
                    (stoc: <?= $o['stoc_curent'] ?> <?= $o['unitate'] ?>)
                </option>
            <?php endwhile; ?>
        </select>
    </div>

    <div>
        <label>Cantitate consumată</label>
        <input type="number" name="cantitate" class="w-full p-2 border rounded" required>
    </div>

    <div>
        <label>Kilometraj mașină</label>
        <input type="number" name="km_masina" class="w-full p-2 border rounded"
               value="<?= $ment['km'] ?? '' ?>" required>
    </div>

    <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Salvează consumul
    </button>

</form>

</div>
</body>
</html>
