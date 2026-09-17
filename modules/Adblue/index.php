<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

// CALCUL STOC TOTAL
$st = $conn->query("
    SELECT 
        (SELECT COALESCE(SUM(cantitate),0) FROM adblue_stoc) -
        (SELECT COALESCE(SUM(cantitate),0) FROM adblue_consum)
        AS stoc
")->fetch_assoc();

$stoc_total = $st['stoc'];

?>
<!DOCTYPE html>
<html>
<head>
<title>AdBlue</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

<h1 class="text-4xl font-bold mb-6">🔵 Modul AdBlue</h1>

<!-- CARD STOC -->
<div class="bg-white p-6 shadow border border-blue-300 rounded-lg mb-8">
    <h2 class="text-2xl font-semibold mb-1">Stoc disponibil</h2>
    <p class="text-3xl font-bold text-blue-700">
        <?= number_format($stoc_total, 2) ?> L
    </p>
</div>

<!-- BUTOANE NAVIGARE -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-6">

    <a href="/flotatrans/Adblue/stoc_list"
       class="block bg-blue-600 text-white p-6 rounded-lg shadow hover:bg-blue-700 transition">
        📦 Gestionare Stoc AdBlue<br>
        <span class="text-sm opacity-80">Intrări în depozit (inclusiv import din PDF)</span>
    </a>

    <a href="/flotatrans/Adblue/list_consum"
       class="block bg-indigo-600 text-white p-6 rounded-lg shadow hover:bg-indigo-700 transition">
        🚛 Consum AdBlue pe camioane<br>
        <span class="text-sm opacity-80">Selectezi camionul, km și litrii — scade din stoc</span>
    </a>

</div>

</div>
</body>
</html>
