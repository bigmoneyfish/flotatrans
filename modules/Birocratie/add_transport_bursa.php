<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$isAdmin = ($_SESSION['user']['role'] === 'admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $denumire   = trim($_POST['denumire'] ?? '');
    $descriere  = trim($_POST['descriere'] ?? '');
    $data_doc   = $_POST['data_doc'] ?? '';
    // Non-adminii NU pot marca documente ca "doar admin" (chiar dacă trimit manual câmpul în POST)
    $doar_admin = ($isAdmin && isset($_POST['doar_admin'])) ? 1 : 0;
    $userId     = $_SESSION['user']['id'];

    if ($denumire === '' || $data_doc === '') {
        $error = "Completează denumirea și data documentului.";
    } elseif (!isset($_FILES['fisier']) || $_FILES['fisier']['error'] !== UPLOAD_ERR_OK) {
        $error = "Fișier invalid";
    } else {
        $uploadDir = __DIR__ . "/../../uploads/transport_bursa/";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $origName = basename($_FILES['fisier']['name']);
        $filename = time() . "_" . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $origName);
        $target   = $uploadDir . $filename;

        if (move_uploaded_file($_FILES['fisier']['tmp_name'], $target)) {
            $stmt = $conn->prepare("
                INSERT INTO birocratie_transport_scanate_bursa
                (denumire, descriere, data_doc, fisier, doar_admin, incarcat_de)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                "ssssii",
                $denumire,
                $descriere,
                $data_doc,
                $filename,
                $doar_admin,
                $userId
            );
            $stmt->execute();

            if (function_exists('addLog')) {
                addLog($conn, "Document transport bursa încărcat", "Nume: $denumire, data: $data_doc");
            }

            header("Location: /flotatrans/Birocratie/index_transport_bursa");
            exit;
        } else {
            $error = "Eroare la upload";
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Adaugă document transport bursa</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">
    <h1 class="text-2xl font-bold mb-4">Adaugă document transport bursa</h1>

    <?php if (!empty($error)): ?>
        <div class="text-red-600 mb-3"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="space-y-4">
        <input type="text" name="denumire" required placeholder="Denumire"
               class="w-full border p-2 rounded">

        <textarea name="descriere" placeholder="Descriere"
                  class="w-full border p-2 rounded"></textarea>

        <input type="date" name="data_doc" required
               class="w-full border p-2 rounded">

        <input type="file" name="fisier" required
               class="w-full border p-2 rounded">

        <?php if ($isAdmin): ?>
            <label class="flex items-center gap-2">
                <input type="checkbox" name="doar_admin">
                Doar admin
            </label>
        <?php else: ?>
            <p class="text-xs text-gray-500">
                Documentul încărcat de tine va fi vizibil tuturor utilizatorilor.
            </p>
        <?php endif; ?>

        <button class="bg-emerald-600 text-white px-4 py-2 rounded">
            Salvează
        </button>
    </form>
</div>
</body>
</html>
