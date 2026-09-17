<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Administrare Sistem</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <h1 class="text-3xl font-bold mb-8">Panou Administrare</h1>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

        <!-- Utilizatori -->
        <a href="/flotatrans/modules/Admin/users"
           class="bg-white p-6 rounded-xl shadow hover:bg-blue-50 transition">
            <h2 class="text-xl font-semibold mb-2">Utilizatori</h2>
            <p>Adaugă, editează sau dezactivează conturi.</p>
        </a>

        <!-- Loguri -->
        <a href="/flotatrans/modules/Logs/list"
           class="bg-white p-6 rounded-xl shadow hover:bg-blue-50 transition">
            <h2 class="text-xl font-semibold mb-2">Jurnal Sistem</h2>
            <p>Istoric complet al acțiunilor din sistem.</p>
        </a>

        <!-- Setări -->
        <a href="settings"
           class="bg-white p-6 rounded-xl shadow hover:bg-blue-50 transition">
            <h2 class="text-xl font-semibold mb-2">Setări (curând)</h2>
            <p>Gestionare configurări aplicație.</p>
        </a>

    </div>

</div>

</body>
</html>
